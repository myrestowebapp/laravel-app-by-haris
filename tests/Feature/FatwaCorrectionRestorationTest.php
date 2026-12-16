<?php

namespace Tests\Feature;

use App\Models\FatwaIntegrityAuditLog;
use App\Models\FatwaIntegrityBackup;
use App\Models\Madhab;
use App\Models\QuestionAndAnswer;
use App\Models\Role;
use App\Models\User;
use App\Services\FatwaIntegrityRestorationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class FatwaCorrectionRestorationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        Cache::flush();
    }

    private function getOrCreateAdmin(): User
    {
        $adminRole = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        return User::firstOrCreate(['email' => 'admin_tester@darulifta.com'], [
            'name'       => 'Admin Tester',
            'despl_name' => 'Admin Tester',
            'password'   => bcrypt('password123'),
            'role_id'    => $adminRole->id,
            'is_active'  => 1,
        ]);
    }

    private function getOrCreateQuestioner(): User
    {
        $role = Role::firstOrCreate(['name' => 'questioner', 'guard_name' => 'web']);
        return User::firstOrCreate(['email' => 'questioner_tester@darulifta.com'], [
            'name'       => 'Questioner User',
            'despl_name' => 'Questioner User',
            'password'   => bcrypt('password123'),
            'role_id'    => $role->id,
            'is_active'  => 1,
        ]);
    }

    /**
     * Test 1: Unauthorized guests or non-admin users cannot access the portal.
     */
    public function test_unauthorized_guest_or_non_admin_cannot_access_portal(): void
    {
        // 1. Guest
        $resGuest = $this->get(route('admin.fatwa-correction.index'));
        $resGuest->assertRedirect();

        // 2. Questioner (Web redirect)
        $questioner = $this->getOrCreateQuestioner();
        $resQuestioner = $this->actingAs($questioner)->get(route('admin.fatwa-correction.index'));
        $resQuestioner->assertRedirect();

        // 3. Questioner (JSON request 403)
        $resQuestionerJson = $this->actingAs($questioner)->getJson(route('admin.fatwa-correction.index'));
        $resQuestionerJson->assertStatus(403);
    }

    /**
     * Test 2: Admin can access portal and view live telemetry metrics.
     */
    public function test_admin_can_access_portal_and_view_metrics(): void
    {
        $admin = $this->getOrCreateAdmin();

        $res = $this->actingAs($admin)->get(route('admin.fatwa-correction.index'));
        $res->assertStatus(200);
        $res->assertSee('Fatwa Data Integrity');
        $res->assertSee('Total Inspected');
        $res->assertSee('Confirmed Collisions');
        $res->assertSee('Live Published Mismatches');
        $res->assertSee('Snapshots Preserved');
    }

    /**
     * Test 3: Viewing show page does not modify database state (strictly read-only).
     */
    public function test_inspection_is_strictly_read_only(): void
    {
        $admin = $this->getOrCreateAdmin();

        $fatwa = QuestionAndAnswer::create([
            'question_id' => 'Q0053',
            'user_id'     => $admin->id,
            'title'       => 'Can I use an alcohol-containing spray?',
            'body'        => 'Can I use an alcohol-containing spray?',
            'answer'      => 'Imam Nawawi Al-Tibyan...',
            'language'    => 'Malayalam',
            'status'      => 'published',
            'is_public'   => true,
        ]);

        $backupCountBefore = FatwaIntegrityBackup::count();

        $res = $this->actingAs($admin)->get(route('admin.fatwa-correction.show', $fatwa->id));
        $res->assertStatus(200);
        $res->assertSee('Q0053');
        $res->assertSee('Current Production Record');
        $res->assertSee('Immutable Original Backup');

        // Confirm access also works using public Question ID (e.g. Q0053)
        $resQid = $this->actingAs($admin)->get(route('admin.fatwa-correction.show', 'Q0053'));
        $resQid->assertStatus(200);
        $resQid->assertSee('Q0053');

        // Confirm zero writes during inspection
        $this->assertEquals($backupCountBefore, FatwaIntegrityBackup::count());
    }

    /**
     * Test 4 & 5: Snapshot creation preserves all fields and SHA-256 hash matches canonical serialization.
     */
    public function test_snapshot_creation_preserves_fields_and_computes_sha256(): void
    {
        $admin = $this->getOrCreateAdmin();

        $fatwa = QuestionAndAnswer::create([
            'question_id' => 'Q0009',
            'user_id'     => $admin->id,
            'title'       => 'Can we eat pork if on edge of death?',
            'body'        => 'Can we eat pork if on edge of death?',
            'answer'      => 'Threading eyebrows is prohibited...',
            'language'    => 'English',
            'status'      => 'published',
            'is_public'   => true,
        ]);

        $service = app(FatwaIntegrityRestorationService::class);
        $backup = $service->createImmutableSnapshot($fatwa, $admin->id, 'Pre-test snapshot', 'test-uuid-1234');

        $this->assertNotNull($backup->id);
        $this->assertEquals('Q0009', $backup->question_id);
        $this->assertEquals($fatwa->id, $backup->record_id);
        $this->assertEquals('Can we eat pork if on edge of death?', $backup->original_body);
        $this->assertEquals('Threading eyebrows is prohibited...', $backup->original_answer);

        // Verify SHA-256 hash
        $this->assertTrue($backup->verifyHash());
        $this->assertTrue($service->verifySnapshotIntegrity($backup, $fatwa));
    }

    /**
     * Test 6: Backup records are immutable and cannot be updated or deleted.
     */
    public function test_backup_cannot_be_updated_or_deleted(): void
    {
        $admin = $this->getOrCreateAdmin();

        $fatwa = QuestionAndAnswer::create([
            'question_id' => 'Q0010',
            'user_id'     => $admin->id,
            'body'        => 'Digital gold question...',
            'answer'      => 'Selling materials for temples...',
            'status'      => 'published',
            'is_public'   => true,
        ]);

        $service = app(FatwaIntegrityRestorationService::class);
        $backup = $service->createImmutableSnapshot($fatwa, $admin->id, 'Testing immutability', 'test-uuid-5678');

        // Try updating
        $this->expectException(\RuntimeException::class);
        $backup->update(['original_title' => 'Tampered Title']);
    }

    /**
     * Test 7 & 8: Restoration executes atomically, creates snapshot, updates approved fields, and logs audit.
     */
    public function test_restoration_executes_atomically_and_logs_audit(): void
    {
        $admin = $this->getOrCreateAdmin();

        $fatwa = QuestionAndAnswer::create([
            'question_id' => 'Q0053',
            'user_id'     => $admin->id,
            'title'       => 'Can I use an alcohol-containing spray?',
            'body'        => 'Can I use an alcohol-containing spray?',
            'answer'      => 'Surah Baqarah Khatm ruling text...',
            'language'    => 'English',
            'status'      => 'published',
            'is_public'   => true,
        ]);

        $service = app(FatwaIntegrityRestorationService::class);

        $result = $service->executeRestoration(
            $fatwa->id,
            [
                'title'    => 'സൂറത്തുൽ ബഖറയുടെ ആദ്യ ഭാഗം ഖത്തം ചെയ്യുമ്പോൾ ഓതൽ',
                'body'     => 'ഖുർആൻ ഖത്തം തീർക്കുമ്പോൾ സൂറത്തുൽ ബഖറയുടെ ആദ്യ ഭാഗം പാരായണം ചെയ്യുന്നതിന്റെ അടിസ്ഥാനം എന്താണ്?',
                'language' => 'Malayalam',
                'status'   => 'published',
                'is_public'=> true,
            ],
            'restore_historical_fatwa',
            'Restoring authentic 2019 Baqarah question text',
            $admin->id
        );

        $this->assertTrue($result['success']);

        // Check updated record
        $refreshed = $fatwa->fresh();
        $this->assertEquals('സൂറത്തുൽ ബഖറയുടെ ആദ്യ ഭാഗം ഖത്തം ചെയ്യുമ്പോൾ ഓതൽ', $refreshed->title);
        $this->assertEquals('ഖുർആൻ ഖത്തം തീർക്കുമ്പോൾ സൂറത്തുൽ ബഖറയുടെ ആദ്യ ഭാഗം പാരായണം ചെയ്യുന്നതിന്റെ അടിസ്ഥാനം എന്താണ്?', $refreshed->body);
        $this->assertEquals('Surah Baqarah Khatm ruling text...', $refreshed->answer);

        // Check backup was created with pre-correction values
        $this->assertEquals(1, FatwaIntegrityBackup::where('record_id', $fatwa->id)->count());
        $savedBackup = FatwaIntegrityBackup::where('record_id', $fatwa->id)->first();
        $this->assertEquals('Can I use an alcohol-containing spray?', $savedBackup->original_body);

        // Check audit log
        $this->assertEquals(1, FatwaIntegrityAuditLog::where('record_id', $fatwa->id)->count());
        $log = FatwaIntegrityAuditLog::where('record_id', $fatwa->id)->first();
        $this->assertEquals('restore_historical_fatwa', $log->action_type);
        $this->assertEquals($admin->id, $log->admin_id);
    }

    /**
     * Test 9: Workflow C forks the displaced community inquiry to the pending queue.
     */
    public function test_workflow_c_forks_displaced_question(): void
    {
        $admin = $this->getOrCreateAdmin();
        $questioner = $this->getOrCreateQuestioner();

        $fatwa = QuestionAndAnswer::create([
            'question_id' => 'Q0053',
            'user_id'     => $questioner->id,
            'title'       => 'Can I use an alcohol-containing spray?',
            'body'        => 'Can I use an alcohol-containing spray?',
            'answer'      => 'Surah Baqarah Khatm answer...',
            'language'    => 'English',
            'status'      => 'published',
            'is_public'   => true,
        ]);

        $service = app(FatwaIntegrityRestorationService::class);

        $result = $service->executeRestoration(
            $fatwa->id,
            [
                'title' => 'Surah Baqarah Khatm Fatwa',
                'body'  => 'What is the ruling on reading initial Baqarah verses upon Khatm?',
                'status'=> 'published',
            ],
            'restore_and_fork',
            'Restoring Q0053 and forking User alcohol spray inquiry',
            $admin->id,
            [
                'body'    => 'Can I use an alcohol-containing spray?',
                'user_id' => $questioner->id,
            ]
        );

        $this->assertNotNull($result['forked_question_id']);

        // Check forked question in database
        $forked = QuestionAndAnswer::where('question_id', $result['forked_question_id'])->first();
        $this->assertNotNull($forked);
        $this->assertEquals($questioner->id, $forked->user_id);
        $this->assertEquals('Can I use an alcohol-containing spray?', $forked->body);
        $this->assertEquals('pending', $forked->status);
        $this->assertNull($forked->answer);
    }

    /**
     * Test 10: Rollback restores pre-correction state without deleting history.
     */
    public function test_rollback_restores_pre_correction_state(): void
    {
        $admin = $this->getOrCreateAdmin();

        $fatwa = QuestionAndAnswer::create([
            'question_id' => 'Q0053',
            'user_id'     => $admin->id,
            'title'       => 'Original Spray Title',
            'body'        => 'Original Spray Body',
            'answer'      => 'Original Answer',
            'status'      => 'published',
            'is_public'   => true,
        ]);

        $service = app(FatwaIntegrityRestorationService::class);

        // 1. Execute restoration
        $restoredResult = $service->executeRestoration(
            $fatwa->id,
            [
                'title' => 'Changed Title',
                'body'  => 'Changed Body',
                'status'=> 'published',
            ],
            'restore_historical_fatwa',
            'First change',
            $admin->id
        );

        $auditLogId = $restoredResult['audit_log']->id;

        // 2. Execute rollback
        $rollbackResult = $service->executeRollback($auditLogId, $admin->id, 'Reverting first change');
        $this->assertTrue($rollbackResult['success']);

        // 3. Verify target record values were restored
        $refreshed = $fatwa->fresh();
        $this->assertEquals('Original Spray Title', $refreshed->title);
        $this->assertEquals('Original Spray Body', $refreshed->body);

        // 4. Verify that previous audit logs and snapshots were NOT deleted
        $this->assertGreaterThanOrEqual(2, FatwaIntegrityAuditLog::where('record_id', $fatwa->id)->count());
        $this->assertGreaterThanOrEqual(2, FatwaIntegrityBackup::where('record_id', $fatwa->id)->count());
    }

    /**
     * Test 11: Candidate search returns results from database and historical archive.
     */
    public function test_candidate_search_returns_candidates(): void
    {
        $admin = $this->getOrCreateAdmin();

        QuestionAndAnswer::create([
            'question_id' => 'Q0200',
            'user_id'     => $admin->id,
            'title'       => 'Fasting during travel ruling',
            'body'        => 'Is it allowed to fast while travelling?',
            'answer'      => 'Fasting during travel is permissible if it does not cause severe hardship...',
            'status'      => 'published',
            'is_public'   => true,
        ]);

        $service = app(FatwaIntegrityRestorationService::class);
        $results = $service->searchCandidates('travel');

        $this->assertNotEmpty($results);
        $this->assertEquals('Q0200', $results[0]['question_id']);
    }

    /** A 2025 question under the old site's answer and references, and the old fatwa from the archive. */
    private function mixedRecord(string $qid = 'Q0010'): array
    {
        $hanafi = Madhab::firstOrCreate(['name' => 'Hanafi']);
        $fatwa = QuestionAndAnswer::create([
            'question_id' => $qid,
            'user_id'     => $this->getOrCreateQuestioner()->id,
            'title'       => 'Digital gold',
            'body'        => 'Is buying digital gold allowed?',
            'answer'      => '<p>Selling materials for temples is &nbsp;disliked.</p>',
            'language'    => 'English',
            'status'      => 'published',
            'is_public'   => true,
            'views'       => 12,
        ]);
        $fatwa->references()->create(['arabic_text' => 'نص من الكتاب', 'book_name' => 'رد المحتار', 'language' => 'Arabic', 'sort_order' => 1, 'is_draft' => false]);

        $old = [
            'question_id' => $qid, 'title' => 'Materials for temples', 'body' => 'May I sell materials for a temple?',
            'language' => 'Malayalam', 'status' => 'published', 'answer' => '<p>Selling materials for temples is disliked.</p>',
            'user_id' => $this->getOrCreateAdmin()->id, 'category_id' => null, 'madhab_id' => $hanafi->id,
            'assigned_mufti_id' => null, 'checked_approved_by' => null, 'created_at' => '2019-09-29 07:12:56',
        ];

        return [$fatwa, $old];
    }

    public function test_separation_command_only_writes_with_apply(): void
    {
        $admin = $this->getOrCreateAdmin();
        [$fatwa, $old] = $this->mixedRecord();
        Cache::put('mongo_migration_dump_index_v2', ['Q0010' => $old]);

        $this->artisan('fatwa:separate-mixed', ['--admin' => $admin->id])->assertSuccessful();
        $this->assertSame('published', $fatwa->fresh()->status);
        $this->assertSame(1, QuestionAndAnswer::count());
        $this->assertSame(0, FatwaIntegrityBackup::count());

        $this->artisan('fatwa:separate-mixed', ['--admin' => $this->getOrCreateQuestioner()->id, '--apply' => true])->assertFailed();
        $this->assertSame(1, QuestionAndAnswer::count());

        Cache::put('mongo_migration_dump_index_v2', ['Q0010' => $old]);
        $this->artisan('fatwa:separate-mixed', ['--admin' => $admin->id, '--apply' => true])->assertSuccessful();
        $this->assertSame(2, QuestionAndAnswer::count());

        // A second run finds nothing left to do
        Cache::put('mongo_migration_dump_index_v2', ['Q0010' => $old]);
        $this->artisan('fatwa:separate-mixed', ['--admin' => $admin->id, '--apply' => true])->assertSuccessful();
        $this->assertSame(2, QuestionAndAnswer::count());
    }

    public function test_separation_gives_the_old_fatwa_the_next_number_outside_the_public_archive(): void
    {
        $admin = $this->getOrCreateAdmin();
        [$fatwa, $old] = $this->mixedRecord();
        QuestionAndAnswer::create(['question_id' => 'Q0732', 'user_id' => $admin->id, 'body' => 'Latest', 'status' => 'pending']);

        $new = app(FatwaIntegrityRestorationService::class)->separateMixedRecord($fatwa->id, $old, $admin->id)->fresh();

        $this->assertSame('Q0733', $new->question_id);
        $this->assertSame('May I sell materials for a temple?', $new->body);
        $this->assertSame($old['madhab_id'], $new->madhab_id);
        $this->assertSame('answered', $new->status);
        $this->assertFalse($new->is_public);
        $this->assertSame('2019-09-29 10:42:56', $new->created_at->format('Y-m-d H:i:s'));
        $this->assertSame(1, $new->draftReferences()->count());

        $fatwa->refresh();
        $this->assertSame('Q0010', $fatwa->question_id);
        $this->assertSame('Is buying digital gold allowed?', $fatwa->body);
        $this->assertSame('pending', $fatwa->status);
        $this->assertNull($fatwa->answer);
        $this->assertSame($this->getOrCreateQuestioner()->id, $fatwa->user_id);
        $this->assertSame(0, $fatwa->references()->count());
        $this->assertSame(0, QuestionAndAnswer::publicArchive()->count());

        $this->assertStringContainsString('temples', FatwaIntegrityBackup::where('record_id', $fatwa->id)->first()->original_answer);
    }

    public function test_one_click_verification_publishes_the_fatwa_with_its_references(): void
    {
        Mail::fake();
        $admin = $this->getOrCreateAdmin();
        [$fatwa, $old] = $this->mixedRecord();
        $new = app(FatwaIntegrityRestorationService::class)->separateMixedRecord($fatwa->id, $old, $admin->id, ['doubt' => 'Check this pair']);

        $this->actingAs($this->getOrCreateQuestioner())->post(route('admin.fatwa-correction.verify', $new->id))->assertRedirect();
        $this->assertSame('answered', $new->fresh()->status);

        $this->actingAs($admin)->get(route('admin.fatwa-correction.waiting'))->assertOk()
            ->assertSee($new->question_id)->assertSee('May I sell materials for a temple?')->assertSee('رد المحتار')
            ->assertSee('Check this pair')
            ->assertSee('action="' . url("admin/fatwa-correction/{$new->id}/verify") . '"', false)->assertSee('Is buying digital gold allowed?');

        // Only records of the waiting list can be published this way
        $this->post(route('admin.fatwa-correction.verify', $fatwa->id))->assertSessionHas('error');
        $this->assertSame('pending', $fatwa->fresh()->status);

        $this->post(route('admin.fatwa-correction.verify', $new->id))->assertSessionHas('success');
        $new->refresh();
        $this->assertSame('published', $new->status);
        $this->assertTrue($new->is_public);
        $this->assertSame(1, $new->references()->count());
        $this->assertSame('2019', $new->published_at->format('Y'));
        $this->assertSame($admin->id, $new->published_by);
        Mail::assertNothingSent();

        $this->post(route('admin.fatwa-correction.verify', $new->id))->assertSessionHas('error');
        $this->get(route('admin.fatwa-correction.waiting'))->assertOk()->assertDontSee('id="fatwa-' . $new->id . '"', false);
        $this->get(route('admin.fatwa-correction.waiting', ['tab' => 'verified']))->assertOk()->assertSee('id="fatwa-' . $new->id . '"', false);
        $this->get(route('admin.fatwa-correction.index'))->assertOk();
        $this->get(route('admin.fatwa-correction.show', $fatwa->id))->assertOk();

        auth()->logout();
        $this->get(route('fatwa.show', $new->id))->assertOk()->assertSee('Materials for temples');
    }

    public function test_separation_and_verification_can_be_undone(): void
    {
        $admin = $this->getOrCreateAdmin();
        $service = app(FatwaIntegrityRestorationService::class);

        [$fatwa, $old] = $this->mixedRecord();
        $new = $service->separateMixedRecord($fatwa->id, $old, $admin->id);
        $service->executeRollback(FatwaIntegrityAuditLog::first()->id, $admin->id, 'Undo separation');

        $fatwa->refresh();
        $this->assertNull(QuestionAndAnswer::find($new->id));
        $this->assertSame('published', $fatwa->status);
        $this->assertStringContainsString('temples', $fatwa->answer);
        $this->assertSame(1, $fatwa->references()->count());
        $this->assertSame(12, $fatwa->views);
        $this->assertSame(1, $service->mixedPublishedQuery()->count());

        $new = $service->separateMixedRecord($fatwa->id, $old, $admin->id);
        $service->verifyAndPublish($new->id, $admin->id, 'Admin');
        $service->executeRollback(FatwaIntegrityAuditLog::where('action_type', 'verify_and_publish')->first()->id, $admin->id, 'Undo verification');
        $new->refresh();
        $this->assertSame('answered', $new->status);
        $this->assertFalse($new->is_public);
        $this->assertSame(1, $new->draftReferences()->count());
        $this->assertSame(1, $service->separatedFatwasQuery()->count());
    }
}
