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

    public function test_answer_sheet_pdf_renders_both_short_question_and_full_question_with_location(): void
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

        $response = $this->actingAs($this->adminUser)
            ->get(route('admin.questions.answer-sheet.pdf', $question));

        $response->assertStatus(200);

        // 1. Institutional branding & metadata
        $response->assertSee('Darul Ifta Kauzariyya');
        $response->assertSee('Q0715');
        $response->assertSee('Mufti Ahmad Kauzari');
        $response->assertSee('data:image/svg+xml');

        // 2. Short Question displayed
        $response->assertSee('Short Question / വിഷയം');
        $response->assertSee('കടം നൽകിയതിന്റെ പേരിൽ ലഭിക്കുന്ന വിലക്കുറവ് റിബായായി പരിഗണിക്കുമോ?');

        // 3. Full Question displayed
        $response->assertSee('Full Question (പൂർണ്ണമായ ചോദ്യം)');
        $response->assertSee('കടം കൊടുത്ത കടയിൽ നിന്ന് സാധനങ്ങൾ വാങ്ങുമ്പോൾ പ്രത്യേക ഇളവ് നൽകുന്നു');

        // 4. Questioner Location displayed (Country and District/State)
        $response->assertSee('Questioner Location:');
        $response->assertSee('India — Aluva, Kerala');

        // 5. STRICT ANONYMITY: Questioner personal identifying data strictly omitted
        $response->assertDontSee('Private Questioner John Doe');
        $response->assertDontSee('strictly.private.inquirer@example.com');
        $response->assertDontSee('+919876543210');
        $response->assertDontSee('9876543210');
        $response->assertDontSee('Strictly Confidential Residential Street 4B');
    }

    public function test_answer_sheet_pdf_generated_dynamically_without_server_disk_storage(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $question = QuestionAndAnswer::create([
            'user_id'     => $this->questionerUser->id,
            'question_id' => 'Q0888',
            'title'       => 'Dynamic PDF Generation Test',
            'body'        => 'Ensuring no file is permanently persisted on the server disk.',
            'status'      => 'pending',
            'madhab_id'   => $this->madhab->id,
            'language'    => 'English',
        ]);

        $response = $this->actingAs($this->adminUser)
            ->get(route('admin.questions.answer-sheet.pdf', $question) . '?download=1');

        $response->assertStatus(200);
        $response->assertHeader('Content-Disposition', 'attachment; filename="Fatwa_Answer_Sheet_Q0888.html"');

        // Assert NO file was permanently written to local storage disk
        $filesInStorage = \Illuminate\Support\Facades\Storage::disk('local')->allFiles();
        $this->assertEmpty($filesInStorage, 'Server storage must remain clean without permanent PDF/HTML files.');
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
        $response->assertHeader('Content-Disposition', 'attachment; filename="Fatwa_Answer_Sheet_Q0999.html"');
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
