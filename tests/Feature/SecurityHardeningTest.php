<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Madhab;
use App\Models\QuestionAndAnswer;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\OtpService;
use App\Services\Mail\EmailContentSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private const XSS = '<p class="ql-align-right">ചോദ്യം</p><img src=x onerror="alert(1)"><script>alert(2)</script>'
        . '<svg onload=alert(3)></svg><p onclick="alert(4)">السؤال</p><a href="javascript:alert(5)">link</a>';

    private User $admin;
    private User $mufti;
    private User $otherMufti;
    private User $asker;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Mail::fake();
        Cache::store('limiter')->flush();
        config(['services.google.client_id' => 'our-client-id']);

        Role::firstOrCreate(['id' => 1], ['name' => 'admin']);
        Role::firstOrCreate(['id' => 2], ['name' => 'mufti']);
        Role::firstOrCreate(['id' => 3], ['name' => 'questioner']);
        Madhab::firstOrCreate(['id' => 1], ['name' => 'Shafi']);
        Category::firstOrCreate(['id' => 1], ['name' => 'General', 'sort_order' => 1]);

        $this->admin = $this->makeUser(1, 'admin@example.com');
        $this->mufti = $this->makeUser(2, 'mufti@example.com');
        $this->otherMufti = $this->makeUser(2, 'other@example.com');
        $this->asker = $this->makeUser(3, 'asker@example.com');
    }

    private function makeUser(int $role, string $email, array $extra = []): User
    {
        return User::create($extra + [
            'role_id' => $role, 'name' => "User $email", 'despl_name' => "User $email", 'email' => $email,
            'password' => bcrypt('correct-password'), 'is_active' => true, 'profile_completed' => true,
        ]);
    }

    private function makeQuestion(array $extra = []): QuestionAndAnswer
    {
        return QuestionAndAnswer::create($extra + [
            'user_id' => $this->asker->id, 'question_id' => 'Q' . random_int(1000, 9999), 'title' => 'Title',
            'body' => '<p>Body</p>', 'status' => 'accepted', 'madhab_id' => 1, 'category_id' => 1,
            'assigned_mufti_id' => $this->mufti->id, 'language' => 'Malayalam',
        ]);
    }

    private function assertNoScript(string $html): void
    {
        foreach (['onerror="alert(1)', '<img src=x', 'alert(2)', 'onload=alert', 'onclick="alert(4)', 'javascript:alert'] as $bad) {
            $this->assertStringNotContainsString($bad, $html);
        }
    }

    // ---- 1. Mufti API ----

    public function test_questioner_and_deactivated_mufti_cannot_use_the_mufti_api(): void
    {
        $question = $this->makeQuestion();
        $inactive = $this->makeUser(2, 'inactive@example.com', ['is_active' => false]);

        foreach ([$this->asker, $inactive] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/mufti/questions')->assertForbidden();
            $this->getJson("/api/mufti/questions/{$question->id}")->assertForbidden()->assertDontSee('Body');
            $this->postJson("/api/mufti/questions/{$question->id}/answer", ['full_answer' => 'x'])->assertForbidden();
        }
    }

    public function test_mufti_cannot_open_or_change_another_muftis_question(): void
    {
        $question = $this->makeQuestion();
        Sanctum::actingAs($this->otherMufti);

        $this->getJson("/api/mufti/questions/{$question->id}")->assertForbidden()->assertDontSee('<p>Body');
        $this->postJson("/api/mufti/questions/{$question->id}/mark-opened")->assertForbidden();
        $this->postJson("/api/mufti/questions/{$question->id}/draft", ['full_answer' => 'x'])->assertForbidden();
        $this->postJson("/api/mufti/questions/{$question->id}/answer", ['full_answer' => 'x', 'summary' => 'x'])->assertForbidden();
        $this->assertSame('accepted', $question->fresh()->status);
    }

    public function test_assigned_mufti_can_read_save_and_submit(): void
    {
        $question = $this->makeQuestion(['body' => self::XSS]);
        Sanctum::actingAs($this->mufti);

        $response = $this->getJson("/api/mufti/questions/{$question->id}")->assertOk();
        $this->assertNoScript($response->json('data.body'));
        $this->assertStringContainsString('ചോദ്യം', $response->json('data.body'));

        $this->postJson("/api/mufti/questions/{$question->id}/draft", ['full_answer' => 'Draft answer text'])->assertOk();
        $this->assertSame(self::XSS, $question->fresh()->body, 'stored question must not be rewritten');

        $this->postJson("/api/mufti/questions/{$question->id}/answer", [
            'full_answer' => 'Final answer text for this question', 'summary' => 'A short summary',
        ])->assertOk();
        $this->assertSame('answered', $question->fresh()->status);
    }

    public function test_app_cannot_take_a_published_fatwa_offline(): void
    {
        $question = $this->makeQuestion(['status' => 'published']);
        Sanctum::actingAs($this->mufti);

        $this->postJson("/api/mufti/questions/{$question->id}/answer", ['full_answer' => 'x', 'summary' => 'x'])->assertStatus(409);
        $this->postJson("/api/mufti/questions/{$question->id}/draft", ['full_answer' => 'x'])->assertStatus(409);
        $this->assertSame('published', $question->fresh()->status);
    }

    public function test_website_code_does_not_open_the_mufti_app_for_a_questioner(): void
    {
        $otp = app(OtpService::class)->issue($this->asker);
        $this->postJson('/api/mufti/verify-otp', ['email' => $this->asker->email, 'otp' => $otp])->assertForbidden();
        $this->postJson('/api/mufti/login', ['email' => $this->asker->email, 'password' => 'correct-password'])->assertForbidden();

        $otp = app(OtpService::class)->issue($this->mufti);
        $response = $this->postJson('/api/mufti/verify-otp', ['email' => $this->mufti->email, 'otp' => $otp])->assertOk();
        $this->assertNotEmpty($response->json('token') ?? $response->json('data.token'));
        $this->assertStringNotContainsString($otp, $response->getContent());
    }

    // ---- 2. Google ----

    private function fakeGoogle(array $info, array $profile = []): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response($info),
            'www.googleapis.com/*' => Http::response($profile),
        ]);
    }

    private function idToken(array $overrides = []): array
    {
        return $overrides + [
            'aud' => 'our-client-id', 'iss' => 'https://accounts.google.com', 'sub' => 'g-1',
            'email' => 'admin@example.com', 'email_verified' => 'true', 'name' => 'Admin',
        ];
    }

    public static function badGoogleTokens(): array
    {
        return [
            'issued for another app' => [['aud' => 'some-other-app']],
            'unverified email' => [['email_verified' => 'false']],
            'wrong issuer' => [['iss' => 'https://evil.example']],
        ];
    }

    #[DataProvider('badGoogleTokens')]
    public function test_bad_google_id_tokens_are_refused(array $overrides): void
    {
        $this->fakeGoogle($this->idToken($overrides));
        $this->postJson('/auth/google/token', ['credential' => 'token'])->assertUnauthorized();
        $this->assertGuest();
        $this->assertNull($this->admin->fresh()->google_id);
    }

    public function test_good_google_tokens_sign_in(): void
    {
        $this->fakeGoogle($this->idToken());
        $this->postJson('/auth/google/token', ['credential' => 'token'])->assertOk();
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_google_access_tokens_are_checked_for_this_site(): void
    {
        $profile = ['sub' => 'g-1', 'email' => 'admin@example.com', 'email_verified' => true, 'name' => 'Admin'];

        $this->fakeGoogle(['aud' => 'our-client-id'], $profile);
        $this->postJson('/auth/google/token', ['access_token' => 'token'])->assertOk();
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_google_access_token_of_another_app_is_refused(): void
    {
        $this->fakeGoogle(['aud' => 'some-other-app'], ['sub' => 'g-1', 'email' => 'admin@example.com', 'email_verified' => true]);
        $this->postJson('/auth/google/token', ['access_token' => 'token'])->assertUnauthorized();
        $this->assertGuest();
    }

    // ---- 3. Limits ----

    public function test_code_is_destroyed_after_five_wrong_attempts_across_all_entry_points(): void
    {
        $otp = app(OtpService::class)->issue($this->mufti);
        $wrong = $otp === '111111' ? '222222' : '111111';

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/login/otp/verify', ['email' => $this->mufti->email, 'otp' => $wrong]);
        }
        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/mufti/verify-otp', ['email' => $this->mufti->email, 'otp' => $wrong]);
        }

        $this->assertNull($this->mufti->fresh()->otp);
        $this->postJson('/login/otp/verify', ['email' => $this->mufti->email, 'otp' => $otp]);
        $this->assertGuest();
    }

    public function test_correct_code_works_once(): void
    {
        $otp = app(OtpService::class)->issue($this->asker);
        $this->postJson('/login/otp/verify', ['email' => $this->asker->email, 'otp' => $otp])->assertOk();
        $this->assertAuthenticatedAs($this->asker);
        $this->assertFalse(app(OtpService::class)->verify($this->asker->fresh(), $otp));
    }

    public function test_expired_or_missing_code_is_refused(): void
    {
        $service = app(OtpService::class);
        $this->assertFalse($service->verify($this->asker, ''));
        $this->assertFalse($service->verify($this->asker, null));
        $this->assertFalse($service->verify(null, '123456'));

        $otp = $service->issue($this->asker);
        $this->travel(16)->minutes();
        $this->assertFalse($service->verify($this->asker, $otp));
    }

    public function test_resend_has_a_cooldown_that_survives_a_site_cache_flush(): void
    {
        $send = fn () => $this->postJson('/login/otp/send', ['login_id' => $this->asker->email]);

        $send()->assertOk();
        Cache::flush();
        $send()->assertStatus(429);
        $this->travel(46)->seconds();
        $send()->assertOk();
    }

    public function test_password_guessing_is_blocked_then_released(): void
    {
        $login = fn ($password) => $this->postJson('/login', ['login_id' => $this->asker->email, 'password' => $password]);

        for ($i = 0; $i < 5; $i++) {
            $this->assertNotSame(429, $login('wrong')->status());
        }
        $login('correct-password')->assertStatus(429);
        $this->assertGuest();

        $this->travel(61)->seconds();
        $login('correct-password')->assertOk();
        $this->assertAuthenticatedAs($this->asker);
    }

    public function test_mobile_password_logins_are_limited(): void
    {
        foreach (['/api/auth/login', '/api/mufti/login'] as $url) {
            Cache::store('limiter')->flush();
            for ($i = 0; $i < 5; $i++) {
                $this->postJson($url, ['email' => $this->mufti->email, 'password' => 'wrong'])->assertUnauthorized();
            }
            $this->postJson($url, ['email' => $this->mufti->email, 'password' => 'correct-password'])->assertStatus(429);
        }
    }

    public function test_password_reset_still_works(): void
    {
        $otp = app(OtpService::class)->issue($this->asker);
        $this->post('/reset-password', [
            'email' => $this->asker->email, 'login_id' => $this->asker->email, 'otp' => $otp,
            'password' => 'new-Password-1', 'password_confirmation' => 'new-Password-1',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(\Hash::check('new-Password-1', $this->asker->fresh()->password));
    }

    // ---- Deactivated staff ----

    public function test_deactivated_mufti_cannot_sign_in_by_any_route(): void
    {
        $mufti = $this->makeUser(2, 'off@example.com', ['is_active' => false]);
        $service = app(OtpService::class);

        $this->postJson('/login', ['login_id' => $mufti->email, 'password' => 'correct-password'])->assertForbidden();
        $this->postJson('/login/otp/verify', ['email' => $mufti->email, 'otp' => $service->issue($mufti)])->assertForbidden();
        $this->post('/verify-otp', ['email' => $mufti->email, 'otp' => $service->issue($mufti->fresh())])->assertRedirect(route('login'));
        $this->postJson('/api/auth/login', ['email' => $mufti->email, 'password' => 'correct-password'])->assertForbidden();
        $this->fakeGoogle($this->idToken(['email' => $mufti->email]));
        $this->postJson('/auth/google/token', ['credential' => 'token'])->assertForbidden();

        $this->assertGuest();
        $this->assertFalse($mufti->fresh()->is_active);
    }

    public function test_open_session_ends_when_a_mufti_is_deactivated(): void
    {
        $this->actingAs($this->mufti)->get(route('mufti.dashboard'))->assertOk();
        $this->mufti->update(['is_active' => false]);
        $this->actingAs($this->mufti->fresh())->get(route('mufti.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_new_questioner_is_still_activated_by_the_email_code(): void
    {
        $new = $this->makeUser(3, 'new@example.com', ['is_active' => false]);
        $this->postJson('/login/otp/verify', ['email' => $new->email, 'otp' => app(OtpService::class)->issue($new)])->assertOk();
        $this->assertTrue($new->fresh()->is_active);
    }

    // ---- Mufti app call alert ----

    public function test_incoming_call_is_shown_until_the_mufti_opens_the_question(): void
    {
        $question = $this->makeQuestion(['status' => 'assigned']);
        Sanctum::actingAs($this->mufti);

        $this->getJson('/api/mufti/check-incoming-calls')->assertOk()
            ->assertJsonPath('has_incoming_call', true)->assertJsonPath('data.id', $question->id);
        $this->postJson("/api/mufti/questions/{$question->id}/mark-opened")->assertOk();
        $this->getJson('/api/mufti/check-incoming-calls')->assertOk()->assertJsonPath('has_incoming_call', false);
    }

    // ---- Selfies ----

    public function test_deletion_selfie_is_stored_privately(): void
    {
        $question = $this->makeQuestion();
        $before = glob(public_path('uploads/audit/selfies/*')) ?: [];
        $jpeg = 'data:image/jpeg;base64,' . base64_encode(UploadedFile::fake()->image('s.jpg')->get());

        $this->actingAs($this->admin)->withSession(['fatwa_del_verified_' . $question->id => true])
            ->deleteJson(route('admin.questions.destroy', $question), ['selfie_image' => $jpeg])->assertOk();

        $this->assertModelMissing($question);
        $this->assertCount(1, Storage::disk('local')->files('audit/selfies'));
        $this->assertSame($before, glob(public_path('uploads/audit/selfies/*')) ?: []);
    }

    // ---- Speed ----

    public function test_cache_survives_logins_and_drafts_but_not_publishing(): void
    {
        $question = $this->makeQuestion();
        $kept = fn () => Cache::get('probe') === 1;
        Cache::put('probe', 1, 600);

        $this->asker->update(['despl_name' => 'New name']);
        $this->mufti->recordLogin();
        $question->update(['draft_answer' => 'draft']);
        $this->assertTrue($kept());

        $question->update(['status' => 'published']);
        $this->assertFalse($kept());

        Cache::put('probe', 1, 600);
        $question->update(['answer' => 'corrected']);
        $this->assertFalse($kept(), 'a corrected published fatwa must appear at once');

        Cache::put('probe', 1, 600);
        $this->mufti->update(['is_active' => false]);
        $this->assertFalse($kept());
    }

    public function test_failed_country_lookup_is_not_repeated_on_every_page(): void
    {
        Http::fake(['ip-api.com/*' => Http::response([], 500)]);
        \App\Models\PortalVisitorLog::logVisit('203.0.113.9', '/a');
        \App\Models\PortalVisitorLog::logVisit('203.0.113.9', '/b');
        Http::assertSentCount(1);
        $this->assertSame(2, \App\Models\PortalVisitorLog::where('ip_address', '203.0.113.9')->count());
    }

    // ---- 4. Files ----

    public function test_user_deletes_only_own_pending_uploads(): void
    {
        $upload = $this->actingAs($this->asker)->post('/question-files/upload', [
            'file' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertOk();
        $path = $upload->json('path');
        Storage::disk('local')->assertExists($path);
        Storage::disk('local')->put('private/secret.txt', 'secret');

        $this->actingAs($this->otherMufti)->postJson('/question-files/delete', ['path' => $path])->assertNotFound();
        foreach (['private/secret.txt', dirname($path) . '/../../../private/secret.txt'] as $bad) {
            $this->actingAs($this->asker)->postJson('/question-files/delete', ['path' => $bad])->assertNotFound();
        }
        Storage::disk('local')->assertExists('private/secret.txt');
        Storage::disk('local')->assertExists($path);

        $this->actingAs($this->asker)->postJson('/question-files/delete', ['path' => $path])->assertOk();
        Storage::disk('local')->assertMissing($path);
    }

    // ---- 5. Script injection ----

    public function test_sanitizer_removes_scripts_and_keeps_text_and_layout(): void
    {
        $clean = EmailContentSanitizer::sanitizeForWeb(self::XSS);
        $this->assertNoScript($clean);
        $this->assertStringContainsString('<p class="ql-align-right">ചോദ്യം</p>', $clean);
        $this->assertStringContainsString('السؤال', $clean);

        $nested = EmailContentSanitizer::sanitizeForWeb('<p>a</p><section><b onmouseover="alert(1)">b</b></section><!--<img src=x onerror=alert(1)>-->');
        $this->assertStringNotContainsString('alert', $nested);

        $plain = EmailContentSanitizer::sanitizeForWeb("ഒന്ന് <img src=x onerror=alert(1)>\nരണ്ട്");
        $this->assertStringNotContainsString('<img', $plain);
        $this->assertStringContainsString('<br', $plain);
    }

    public function test_question_pages_do_not_run_a_questioners_script(): void
    {
        $title = '<img src=x onerror=alert(9)>';
        $question = $this->makeQuestion(['body' => self::XSS, 'title' => $title, 'status' => 'pending', 'assigned_mufti_id' => null]);
        $assigned = $this->makeQuestion(['body' => self::XSS, 'title' => $title]);

        $pages = [
            [$this->admin, route('admin.questions.show', $question)],
            [$this->admin, route('admin.questions.show', $assigned)],
            [$this->mufti, route('mufti.questions.show', $assigned)],
        ];
        foreach ($pages as [$user, $url]) {
            $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('ചോദ്യം', $html);
            $this->assertNoScript($html);
        }

        $this->assertNoScript(\App\Services\FatwaAnswerSheetService::renderHtml($assigned));
    }

    public function test_published_fatwa_schema_cannot_close_its_script_tag(): void
    {
        $question = $this->makeQuestion([
            'status' => 'published', 'title' => 'x</script><script>alert(2)</script>', 'body' => self::XSS,
            'answer' => '<p>Answer</p>', 'published_at' => now(),
        ]);
        $html = $this->get(route('fatwa.show', $question))->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(2)', $html);
    }

    public function test_avatar_is_never_stored_with_a_web_page_extension(): void
    {
        $image = UploadedFile::fake()->image('a.jpg');
        $file = new UploadedFile($image->getPathname(), 'evil.html', 'image/jpeg', null, true);
        $before = glob(public_path('assets/img/avatars/*')) ?: [];

        $this->actingAs($this->asker)->put('/user/profile', [
            'name' => 'Asker', 'despl_name' => 'Asker', 'email' => $this->asker->email, 'country_code' => '+91',
            'mobile' => '9876543210', 'country' => 'India', 'state' => 'Kerala', 'district' => 'Aluva', 'avatar_file' => $file,
        ])->assertSessionHasNoErrors();

        $new = array_diff(glob(public_path('assets/img/avatars/*')) ?: [], $before);
        foreach ($new as $path) {
            @unlink($path);
        }
        $this->assertCount(1, $new);
        foreach ($new as $path) {
            $this->assertMatchesRegularExpression('/\.(jpe?g|png|gif|webp)$/', $path);
        }
        $this->assertStringEndsNotWith('.html', (string) $this->asker->fresh()->avatar);
    }
}
