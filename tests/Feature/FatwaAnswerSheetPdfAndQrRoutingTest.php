<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Madhab;
use App\Models\QuestionAndAnswer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FatwaAnswerSheetPdfAndQrRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $muftiUser;
    protected User $otherMuftiUser;
    protected User $verifierMuftiUser;
    protected User $questionerUser;
    protected Madhab $madhab;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        \Illuminate\Support\Facades\Storage::fake('local');

        $roleAdmin      = Role::firstOrCreate(['id' => 1], ['name' => 'admin']);
        $roleMufti      = Role::firstOrCreate(['id' => 2], ['name' => 'mufti']);
        $roleQuestioner = Role::firstOrCreate(['id' => 3], ['name' => 'questioner']);

        $this->adminUser = User::create([
            'role_id'           => $roleAdmin->id,
            'name'              => 'Chief Admin',
            'despl_name'        => 'Chief Admin',
            'email'             => 'admin.test@darulifta.org',
            'password'          => bcrypt('password123'),
            'is_active'         => true,
            'profile_completed' => true,
        ]);

        $this->muftiUser = User::create([
            'role_id'           => $roleMufti->id,
            'name'              => 'Mufti Ahmad Kauzari',
            'despl_name'        => 'Mufti Ahmad Kauzari',
            'email'             => 'mufti.ahmad@darulifta.org',
            'password'          => bcrypt('password123'),
            'is_active'         => true,
            'profile_completed' => true,
        ]);

        $this->otherMuftiUser = User::create([
            'role_id'           => $roleMufti->id,
            'name'              => 'Mufti Khalid',
            'despl_name'        => 'Mufti Khalid',
            'email'             => 'mufti.khalid@darulifta.org',
            'password'          => bcrypt('password123'),
            'is_active'         => true,
            'profile_completed' => true,
        ]);

        $this->verifierMuftiUser = User::create([
            'role_id'           => $roleMufti->id,
            'name'              => 'Mufti Verifier Board',
            'despl_name'        => 'Mufti Verifier Board',
            'email'             => 'verifier.mufti@darulifta.org',
            'password'          => bcrypt('password123'),
            'can_check_approve' => true,
            'is_active'         => true,
            'profile_completed' => true,
        ]);

        $this->questionerUser = User::create([
            'role_id'           => $roleQuestioner->id,
            'name'              => 'Private Questioner John Doe',
            'despl_name'        => 'Private Questioner',
            'email'             => 'strictly.private.inquirer@example.com',
            'mobile'            => '+919876543210',
            'country'           => 'India',
            'state'             => 'Kerala',
            'district'          => 'Aluva',
            'address_line_1'    => 'Strictly Confidential Residential Street 4B',
            'password'          => bcrypt('password123'),
            'is_active'         => true,
            'profile_completed' => true,
        ]);

        $this->madhab = Madhab::firstOrCreate(['id' => 1], ['name' => 'Shafi']);
        $this->category = Category::firstOrCreate(['id' => 1], ['name' => 'Financial Transactions', 'sort_order' => 1]);
    }

    public function test_answer_sheet_template_renders_short_and_full_question_with_location_and_zero_pii(): void
    {
        $question = QuestionAndAnswer::create([
            'user_id'            => $this->questionerUser->id,
            'question_id'        => 'Q0715',
            'title'              => 'കടം നൽകിയതിന്റെ പേരിൽ ലഭിക്കുന്ന വിലക്കുറവ് റിബായായി പരിഗണിക്കുമോ?',
            'body'               => '<p>ഞാൻ ഒരു വ്യക്തിക്ക് കുറച്ച് പണം കടമായി നൽകിയിരുന്നു. കടം കൊടുത്ത കടയിൽ നിന്ന് സാധനങ്ങൾ വാങ്ങുമ്പോൾ പ്രത്യേക ഇളവ് നൽകുന്നു. ഇത് റിബ ആകുമോ?</p>',
            'status'             => 'accepted',
            'madhab_id'          => $this->madhab->id,
            'category_id'        => $this->category->id,
            'assigned_mufti_id'  => $this->muftiUser->id,
            'language'           => 'Malayalam',
        ]);

        $html = \App\Services\FatwaAnswerSheetService::renderHtml($question);

        // 1. Institutional branding, Arabic header, & metadata
        $this->assertStringContainsString('Darul Ifta Kauzariyya', $html);
        $this->assertStringContainsString('دار الإفتاء الكوثرية', $html);
        $this->assertStringContainsString('Q0715', $html);
        $this->assertStringContainsString('Mufti Ahmad Kauzari', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);

        // 2. Short Question displayed
        $this->assertStringContainsString('Short Question / വിഷയം', $html);
        $this->assertStringContainsString('കടം നൽകിയതിന്റെ പേരിൽ ലഭിക്കുന്ന വിലക്കുറവ് റിബായായി പരിഗണിക്കുമോ?', $html);

        // 3. Full Question displayed
        $this->assertStringContainsString('Full Question (പൂർണ്ണമായ ചോദ്യം)', $html);
        $this->assertStringContainsString('കടം കൊടുത്ത കടയിൽ നിന്ന് സാധനങ്ങൾ വാങ്ങുമ്പോൾ പ്രത്യേക ഇളവ് നൽകുന്നു', $html);

        // 4. Questioner Location displayed (Country and District/State)
        $this->assertStringContainsString('Questioner Location:', $html);
        $this->assertStringContainsString('India — Aluva, Kerala', $html);

        // 5. No browser print script or floating HTML toolbar
        $this->assertStringNotContainsString('window.print()', $html);
        $this->assertStringNotContainsString('pdf-toolbar', $html);

        // 6. STRICT ANONYMITY: Questioner personal identifying data strictly omitted
        $this->assertStringNotContainsString('Private Questioner John Doe', $html);
        $this->assertStringNotContainsString('strictly.private.inquirer@example.com', $html);
        $this->assertStringNotContainsString('+919876543210', $html);
        $this->assertStringNotContainsString('9876543210', $html);
        $this->assertStringNotContainsString('Strictly Confidential Residential Street 4B', $html);
    }

    public function test_answer_sheet_endpoint_returns_valid_server_rendered_a4_pdf_and_persists_once(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $question = QuestionAndAnswer::create([
            'user_id'     => $this->questionerUser->id,
            'question_id' => 'Q0888',
            'title'       => 'കടം നൽകിയതിന്റെ പേരിൽ ലഭിക്കുന്ന വിലക്കുറവ് റിബായായി പരിഗണിക്കുമോ?',
            'body'        => 'ഞാൻ ഒരു വ്യക്തിക്ക് കുറച്ച് പണം കടമായി നൽകിയിരുന്നു.',
            'status'      => 'accepted',
            'madhab_id'   => $this->madhab->id,
            'language'    => 'Malayalam',
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('admin.questions.answer-sheet.pdf', $question) . '?download=1');

        $expectedFilename = 'fatwa-answer-sheet-' . $question->id . '.pdf';

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('Content-Disposition', 'attachment; filename="' . $expectedFilename . '"');

        $pdfBytes = $response->getContent();
        $this->assertTrue(str_starts_with($pdfBytes, '%PDF-'), 'Response must be genuine PDF binary starting with %PDF-');
        $this->assertStringNotContainsString('<!DOCTYPE html>', $pdfBytes);
        // Verify A4 page dimensions (595.28 x 841.89 pts) inside PDF MediaBox
        $this->assertMatchesRegularExpression('/595\.28\d*\s+841\.89\d*/', $pdfBytes);

        // One short fatwa must fit on one page (it once spread over hundreds)
        $this->assertSame(1, preg_match_all('~/Type\s*/Page\b~', $pdfBytes));

        // Verify persisted PDF in local storage and DB reference updated
        $question->refresh();
        $expectedStoragePath = 'fatwa-answer-sheets/' . $expectedFilename;
        $this->assertEquals($expectedStoragePath, $question->answer_sheet_path);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($expectedStoragePath);

        $storedBytes = \Illuminate\Support\Facades\Storage::disk('local')->get($expectedStoragePath);
        $this->assertTrue(str_starts_with($storedBytes, '%PDF-'));

        // Verify second request reuses stored PDF without creating duplicate files
        $response2 = $this->actingAs($this->adminUser)
            ->get(route('admin.questions.answer-sheet.pdf', $question));
        $response2->assertStatus(200);
        $response2->assertHeader('Content-Type', 'application/pdf');
        $this->assertCount(1, \Illuminate\Support\Facades\Storage::disk('local')->allFiles('fatwa-answer-sheets'));
        $this->assertSame($storedBytes, $response2->getContent());

        // A PDF stored before the template last changed is made again
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        $disk->put($expectedStoragePath, '%PDF-' . str_repeat('old sheet ', 20));
        touch($disk->path($expectedStoragePath), filemtime(resource_path('views/admin/questions/answer-sheet-pdf.blade.php')) - 60);
        \Illuminate\Support\Facades\DB::table('question_and_answer')->where('id', $question->id)->update(['updated_at' => now()->subYears(5)]);
        clearstatcache();
        $response3 = $this->actingAs($this->adminUser)
            ->get(route('admin.questions.answer-sheet.pdf', $question));
        $response3->assertStatus(200);
        $this->assertStringNotContainsString('old sheet', $response3->getContent());
    }

    public function test_pdf_download_button_available_across_all_statuses_including_pending_and_published(): void
    {
        $pendingQ = QuestionAndAnswer::create([
            'user_id'     => $this->questionerUser->id,
            'question_id' => 'Q1001',
            'title'       => 'Pending Question for PDF Test',
            'body'        => 'Pending inquiry body',
            'status'      => 'pending',
            'madhab_id'   => $this->madhab->id,
        ]);

        $acceptedQ = QuestionAndAnswer::create([
            'user_id'     => $this->questionerUser->id,
            'question_id' => 'Q1002',
            'title'       => 'Accepted Question for PDF Test',
            'body'        => 'Accepted inquiry body',
            'status'      => 'accepted',
            'madhab_id'   => $this->madhab->id,
        ]);

        $publishedQ = QuestionAndAnswer::create([
            'user_id'     => $this->questionerUser->id,
            'question_id' => 'Q1003',
            'title'       => 'Published Question for PDF Test',
            'body'        => 'Published inquiry body',
            'status'      => 'published',
            'madhab_id'   => $this->madhab->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('admin.questions.index'));

        $response->assertStatus(200);

        // Download link must be present for Pending, Accepted and Published questions
        $response->assertSee(route('admin.questions.answer-sheet.pdf', $pendingQ) . '?download=1');
        $response->assertSee(route('admin.questions.answer-sheet.pdf', $acceptedQ) . '?download=1');
        $response->assertSee(route('admin.questions.answer-sheet.pdf', $publishedQ) . '?download=1');
    }

    public function test_only_a_published_fatwa_carries_its_answer_and_references(): void
    {
        $question = QuestionAndAnswer::create([
            'user_id'      => $this->questionerUser->id,
            'question_id'  => 'Q0777',
            'title'        => 'Fasting',
            'body'         => 'Is it sunnah?',
            'answer'       => '<p style="color:red" onclick="x()">Yes, it is sunnah. 🔖</p><p><br></p><p>قال رسول الله</p><script>bad()</script>',
            'draft_answer' => 'Unfinished draft text',
            'status'       => 'answered',
            'madhab_id'    => $this->madhab->id,
            'language'     => 'English',
        ]);
        \App\Models\Reference::create([
            'question_and_answer_id' => $question->id, 'arabic_text' => 'نص المرجع', 'book_name' => 'Fath (Vol: ٦)',
            'language' => 'Arabic', 'sort_order' => 0, 'is_draft' => false,
        ]);

        $html = \App\Services\FatwaAnswerSheetService::renderHtml($question->fresh());
        $this->assertStringNotContainsString('Yes, it is sunnah', $html);
        $this->assertStringNotContainsString('Unfinished draft text', $html);
        $this->assertStringContainsString('class="ruled-line"', $html);

        $question->update(['status' => 'published', 'is_public' => true, 'published_at' => now()]);
        $html = \App\Services\FatwaAnswerSheetService::renderHtml($question->fresh());
        $this->assertStringContainsString('<p>Yes, it is sunnah. </p><p class="lang-arabic">قال رسول الله</p>', $html);
        $this->assertStringContainsString('نص المرجع', $html);
        $this->assertStringContainsString('Fath (Vol: ٦)', $html);
        $this->assertStringNotContainsString('Unfinished draft text', $html);
        $this->assertStringNotContainsString('bad()', $html);
        $this->assertStringNotContainsString('class="ruled-line"', $html);

        $pdf = \App\Services\FatwaAnswerSheetService::generatePdfBinary($question->fresh());
        $this->assertSame(1, preg_match_all('~/Type\s*/Page\b~', $pdf));
    }

    public function test_authorized_mufti_can_download_answer_sheet(): void
    {
        $question = QuestionAndAnswer::create([
            'user_id'           => $this->questionerUser->id,
            'question_id'       => 'Q0999',
            'title'             => 'Mufti Download Authorization Test',
            'body'              => 'Question accessible to authorized scholar',
            'status'            => 'assigned',
            'madhab_id'         => $this->madhab->id,
            'assigned_mufti_id' => $this->muftiUser->id,
        ]);

        $response = $this->actingAs($this->muftiUser)
            ->get(route('admin.questions.answer-sheet.pdf', $question) . '?download=1');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('Content-Disposition', 'attachment; filename="fatwa-answer-sheet-' . $question->id . '.pdf"');
        $this->assertTrue(str_starts_with($response->getContent(), '%PDF-'));
    }

    public function test_unauthorized_questioner_or_guest_denied_pdf_access(): void
    {
        $question = QuestionAndAnswer::create([
            'user_id'           => $this->questionerUser->id,
            'question_id'       => 'Q1000',
            'title'             => 'Confidential Inquiry',
            'body'              => 'Confidential inquiry body',
            'status'            => 'accepted',
            'madhab_id'         => $this->madhab->id,
            'assigned_mufti_id' => $this->muftiUser->id,
        ]);

        // 1. Unauthenticated guest is redirected to login
        $guestResponse = $this->get(route('admin.questions.answer-sheet.pdf', $question));
        $guestResponse->assertRedirect(route('login'));

        // 2. Regular questioner is denied with 403 Forbidden
        $questionerResponse = $this->actingAs($this->questionerUser)
            ->get(route('admin.questions.answer-sheet.pdf', $question));
        $questionerResponse->assertStatus(403);
    }

    public function test_qr_routing_redirects_unauthenticated_guest_to_login_with_intended_url(): void
    {
        $question = QuestionAndAnswer::create([
            'user_id'     => $this->questionerUser->id,
            'question_id' => 'Q0715',
            'title'       => 'Test Inquiry Title',
            'body'        => 'Test question body',
            'status'      => 'accepted',
            'madhab_id'   => $this->madhab->id,
        ]);

        $response = $this->get(route('fatwa.workflow.qr', $question->question_id));

        $response->assertRedirect(route('login'));
        $this->assertEquals(url()->route('fatwa.workflow.qr', $question->question_id), session('url.intended'));
    }

    public function test_qr_routing_redirects_assigned_mufti_to_answer_drafting_interface(): void
    {
        $question = QuestionAndAnswer::create([
            'user_id'           => $this->questionerUser->id,
            'question_id'       => 'Q0715',
            'title'             => 'Test Inquiry Title',
            'body'              => 'Test question body',
            'status'            => 'accepted',
            'madhab_id'         => $this->madhab->id,
            'assigned_mufti_id' => $this->muftiUser->id,
        ]);

        $response = $this->actingAs($this->muftiUser)
            ->get(route('fatwa.workflow.qr', $question->question_id));

        $response->assertRedirect(route('mufti.questions.show', $question));
    }

    public function test_qr_routing_redirects_admin_to_admin_question_dossier(): void
    {
        $question = QuestionAndAnswer::create([
            'user_id'     => $this->questionerUser->id,
            'question_id' => 'Q0715',
            'title'       => 'Test Inquiry Title',
            'body'        => 'Test question body',
            'status'      => 'accepted',
            'madhab_id'   => $this->madhab->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('fatwa.workflow.qr', $question->question_id));

        $response->assertRedirect(route('admin.questions.show', $question));
    }

    public function test_qr_routing_redirects_verifier_mufti_to_verification_page(): void
    {
        $question = QuestionAndAnswer::create([
            'user_id'             => $this->questionerUser->id,
            'question_id'         => 'Q0715',
            'title'               => 'Test Inquiry Title',
            'body'                => 'Test question body',
            'status'              => 'accepted',
            'madhab_id'           => $this->madhab->id,
            'checked_approved_by' => $this->verifierMuftiUser->id,
        ]);

        $response = $this->actingAs($this->verifierMuftiUser)
            ->get(route('fatwa.workflow.qr', $question->question_id));

        $response->assertRedirect(route('admin.questions.verify', $question));
    }

    public function test_qr_routing_denies_unauthorized_user_with_403_and_zero_question_leakage(): void
    {
        $question = QuestionAndAnswer::create([
            'user_id'            => $this->questionerUser->id,
            'question_id'        => 'Q0715',
            'title'              => 'Top Secret Fatwa Ruling Involving Royal Inheritance',
            'body'               => 'Detailed private sensitive inquiry body text that must never be leaked to public.',
            'status'             => 'accepted',
            'madhab_id'          => $this->madhab->id,
            'assigned_mufti_id'  => $this->muftiUser->id,
        ]);

        $response = $this->actingAs($this->questionerUser)
            ->get(route('fatwa.workflow.qr', $question->question_id));

        $response->assertStatus(403);
        $response->assertViewIs('errors.qr-unauthorized');
        $response->assertSee('403 · Authorization Required');

        $response->assertDontSee('Top Secret Fatwa Ruling Involving Royal Inheritance');
        $response->assertDontSee('Detailed private sensitive inquiry body text');
    }
}
