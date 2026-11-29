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
            'password'          => bcrypt('password123'),
            'is_active'         => true,
            'profile_completed' => true,
        ]);

        $this->madhab = Madhab::firstOrCreate(['id' => 1], ['name' => 'Shafi']);
        $this->category = Category::firstOrCreate(['id' => 1], ['name' => 'Financial Transactions', 'sort_order' => 1]);
    }

    public function test_accept_and_save_action_via_ajax_generates_pdf_url_and_persists_status(): void
    {
        $question = QuestionAndAnswer::create([
            'user_id'     => $this->questionerUser->id,
            'question_id' => 'Q0715',
            'title'       => 'കടം നൽകിയതിന്റെ പേരിൽ ലഭിക്കുന്ന വിലക്കുറവ് റിബായായി പരിഗണിക്കുമോ?',
            'body'        => 'കടം കൊടുത്ത കടയിൽ നിന്ന് സാധനങ്ങൾ വാങ്ങുമ്പോൾ പ്രത്യേക ഇളവ് നൽകുന്നു. ഇത് റിബ ആകുമോ?',
            'question'    => 'കടം കൊടുത്ത കടയിൽ നിന്ന് സാധനങ്ങൾ വാങ്ങുമ്പോൾ പ്രത്യേക ഇളവ് നൽകുന്നു. ഇത് റിബ ആകുമോ?',
            'status'      => 'pending',
            'madhab_id'   => $this->madhab->id,
            'language'    => 'Malayalam',
        ]);

        $response = $this->actingAs($this->adminUser)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->post(route('admin.questions.accept', $question), [
                'title'       => 'കടം നൽകിയതിന്റെ പേരിൽ ലഭിക്കുന്ന വിലക്കുറവ് റിബായായി പരിഗണിക്കുമോ?',
                'language'    => 'Malayalam',
                'category_id' => $this->category->id,
            ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'redirect_url',
                'pdf_url',
            ]);

        $this->assertDatabaseHas('question_and_answer', [
            'id'          => $question->id,
            'status'      => 'accepted',
            'category_id' => $this->category->id,
        ]);
    }

    public function test_answer_sheet_pdf_renders_and_strictly_omits_all_questioner_personal_details(): void
    {
        $question = QuestionAndAnswer::create([
            'user_id'            => $this->questionerUser->id,
            'question_id'        => 'Q0715',
            'title'              => 'കടം നൽകിയതിന്റെ പേരിൽ ലഭിക്കുന്ന വിലക്കുറവ് റിബായായി പരിഗണിക്കുമോ?',
            'body'               => 'കടം കൊടുത്ത കടയിൽ നിന്ന് സാധനങ്ങൾ വാങ്ങുമ്പോൾ പ്രത്യേക ഇളവ് നൽകുന്നു.',
            'question'           => 'കടം കൊടുത്ത കടയിൽ നിന്ന് സാധനങ്ങൾ വാങ്ങുമ്പോൾ പ്രത്യേക ഇളവ് നൽകുന്നു.',
            'status'             => 'accepted',
            'madhab_id'          => $this->madhab->id,
            'category_id'        => $this->category->id,
            'assigned_mufti_id'  => $this->muftiUser->id,
            'language'           => 'Malayalam',
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('admin.questions.answer-sheet.pdf', $question));

        $response->assertStatus(200);

        // Assert essential institutional & fatwa details exist
        $response->assertSee('Darul Ifta Kauzariyya');
        $response->assertSee('Q0715');
        $response->assertSee('കടം നൽകിയതിന്റെ പേരിൽ ലഭിക്കുന്ന വിലക്കുറവ്');
        $response->assertSee('Mufti Ahmad Kauzari');
        $response->assertSee('data:image/svg+xml;utf8');

        // STRICT PRIVACY ASSERTIONS: Zero questioner details should appear
        $response->assertDontSee('Private Questioner John Doe');
        $response->assertDontSee('strictly.private.inquirer@example.com');
        $response->assertDontSee('+919876543210');
        $response->assertDontSee('9876543210');
    }

    public function test_qr_routing_redirects_unauthenticated_guest_to_login_with_intended_url(): void
    {
        $question = QuestionAndAnswer::create([
            'user_id'     => $this->questionerUser->id,
            'question_id' => 'Q0715',
            'title'       => 'Test Inquiry Title',
            'body'        => 'Test question body',
            'question'    => 'Test question body',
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
            'question'          => 'Test question body',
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
            'question'    => 'Test question body',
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
            'question'            => 'Test question body',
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
            'question'           => 'Detailed private sensitive inquiry body text that must never be leaked to public.',
            'status'             => 'accepted',
            'madhab_id'          => $this->madhab->id,
            'assigned_mufti_id'  => $this->muftiUser->id,
        ]);

        // Regular questioner user tries to access QR
        $response = $this->actingAs($this->questionerUser)
            ->get(route('fatwa.workflow.qr', $question->question_id));

        $response->assertStatus(403);
        $response->assertViewIs('errors.qr-unauthorized');
        $response->assertSee('403 · Authorization Required');

        // Verify zero leakage of question title and body
        $response->assertDontSee('Top Secret Fatwa Ruling Involving Royal Inheritance');
        $response->assertDontSee('Detailed private sensitive inquiry body text');
    }

    public function test_accept_action_persists_pdf_document_in_storage_disk(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $question = QuestionAndAnswer::create([
            'user_id'     => $this->questionerUser->id,
            'question_id' => 'Q0888',
            'title'       => 'Persistent Answer Sheet Storage Test',
            'body'        => 'Verifying whether the answer sheet HTML/PDF is persisted into storage.',
            'question'    => 'Verifying whether the answer sheet HTML/PDF is persisted into storage.',
            'status'      => 'pending',
            'madhab_id'   => $this->madhab->id,
            'language'    => 'English',
        ]);

        $this->actingAs($this->adminUser)
            ->post(route('admin.questions.accept', $question), [
                'title'       => 'Persistent Answer Sheet Storage Test',
                'language'    => 'English',
                'category_id' => $this->category->id,
            ]);

        $expectedPath = 'fatwa_answer_sheets/answer_sheet_Q0888.html';
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($expectedPath);

        $question->refresh();
        $this->assertEquals($expectedPath, $question->answer_sheet_path);
    }

    public function test_assigned_mufti_is_authorized_to_download_persisted_answer_sheet(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $question = QuestionAndAnswer::create([
            'user_id'           => $this->questionerUser->id,
            'question_id'       => 'Q0999',
            'title'             => 'Assigned Mufti Download Authorization Test',
            'body'              => 'Question assigned to Mufti Ahmad Kauzari',
            'question'          => 'Question assigned to Mufti Ahmad Kauzari',
            'status'            => 'accepted',
            'madhab_id'         => $this->madhab->id,
            'assigned_mufti_id' => $this->muftiUser->id,
        ]);

        // Pre-generate and persist
        \App\Services\FatwaAnswerSheetService::generateAndPersist($question);

        $response = $this->actingAs($this->muftiUser)
            ->get(route('admin.questions.answer-sheet.pdf', $question) . '?download=1');

        $response->assertStatus(200);
        $response->assertHeader('Content-Disposition', 'attachment; filename="Fatwa_Answer_Sheet_Q0999.html"');
    }

    public function test_unassigned_mufti_is_denied_access_to_confidential_answer_sheet(): void
    {
        $question = QuestionAndAnswer::create([
            'user_id'           => $this->questionerUser->id,
            'question_id'       => 'Q1000',
            'title'             => 'Confidential Inquiry Assigned to Another Mufti',
            'body'              => 'Confidential inquiry body',
            'question'          => 'Confidential inquiry body',
            'status'            => 'accepted',
            'madhab_id'         => $this->madhab->id,
            'assigned_mufti_id' => $this->muftiUser->id, // Assigned to Ahmad, not Khalid
        ]);

        $response = $this->actingAs($this->otherMuftiUser)
            ->get(route('admin.questions.answer-sheet.pdf', $question));

        $response->assertStatus(403);
    }

    public function test_admin_questions_index_renders_download_button_for_accepted_questions(): void
    {
        $acceptedQ = QuestionAndAnswer::create([
            'user_id'     => $this->questionerUser->id,
            'question_id' => 'Q1001',
            'title'       => 'Accepted Question for Index Test',
            'body'        => 'Inquiry body',
            'question'    => 'Inquiry body',
            'status'      => 'accepted',
            'madhab_id'   => $this->madhab->id,
        ]);

        $pendingQ = QuestionAndAnswer::create([
            'user_id'     => $this->questionerUser->id,
            'question_id' => 'Q1002',
            'title'       => 'Pending Question for Index Test',
            'body'        => 'Inquiry body',
            'question'    => 'Inquiry body',
            'status'      => 'pending',
            'madhab_id'   => $this->madhab->id,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('admin.questions.index'));

        $response->assertStatus(200);
        // Assert download button for accepted question
        $response->assertSee(route('admin.questions.answer-sheet.pdf', $acceptedQ) . '?download=1');
        // Assert disabled indicator for pending question
        $response->assertSee('Answer Sheet PDF available once inquiry is accepted');
    }
}
