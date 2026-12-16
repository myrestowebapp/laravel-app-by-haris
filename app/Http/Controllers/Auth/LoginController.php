<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\LoginThrottle;
use App\Services\Auth\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function __construct(private OtpService $otpService, private LoginThrottle $loginThrottle)
    {
    }

    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function checkAccount(Request $request)
    {
        $request->validate([
            'login_id' => ['required', 'string'],
        ]);

        $login_type = filter_var($request->login_id, FILTER_VALIDATE_EMAIL) ? 'email' : 'mobile';
        $user = \App\Models\User::where($login_type, $request->login_id)->first();

        if ($user) {
            $avatarUrl = null;
            if ($user->avatar) {
                $avatarUrl = str_starts_with($user->avatar, 'http') ? $user->avatar : asset($user->avatar);
            }

            $rawRole = strtolower($user->role?->name ?? 'questioner');
            $roleLabel = match($rawRole) {
                'admin' => 'Admin',
                'mufti' => 'Mufti',
                'questioner', 'user' => 'Questioner',
                default => ucfirst($rawRole)
            };

            return response()->json([
                'exists'   => true,
                'name'     => $user->despl_name ?: $user->name,
                'email'    => $user->email,
                'avatar'   => $avatarUrl,
                'initial'  => strtoupper(mb_substr($user->name ?: 'U', 0, 1)),
                'role'     => $roleLabel,
                'role_raw' => $rawRole,
            ]);
        }

        return response()->json(['exists' => false]);
    }

    public function login(Request $request)
    {
        $request->validate([
            'login_id' => ['required', 'string'],
            'password' => ['required'],
        ]);

        $login_type = filter_var($request->login_id, FILTER_VALIDATE_EMAIL) ? 'email' : 'mobile';

        $account = \App\Models\User::where($login_type, $request->login_id)->first();

        if ($wait = $this->loginThrottle->blockedFor($account, $request->login_id, $request->ip())) {
            $message = LoginThrottle::message($wait);

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $message], 429);
            }

            return back()->withErrors(['login_id' => $message])->onlyInput('login_id');
        }

        // Checked after the password, so the message does not reveal an account's status to strangers
        if ($account?->isDeactivatedStaff() && Auth::validate([$login_type => $request->login_id, 'password' => $request->password])) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => \App\Models\User::DEACTIVATED_MESSAGE], 403);
            }

            return back()->withErrors(['login_id' => \App\Models\User::DEACTIVATED_MESSAGE])->onlyInput('login_id');
        }

        if (Auth::attempt([$login_type => $request->login_id, 'password' => $request->password], $request->boolean('remember'))) {
            $this->loginThrottle->succeeded($account, $request->login_id, $request->ip());
            $request->session()->regenerate();

            $user = Auth::user();
            $defaultUrl = $this->redirectBasedOnRoleUrl($user);

            // Prevent redirecting to API/JSON endpoints after login
            $intendedUrl = session()->pull('url.intended', $defaultUrl);
            if (str_contains($intendedUrl, '/api/') || str_contains($intendedUrl, '.json')) {
                $intendedUrl = $defaultUrl;
            }

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success'      => true,
                    'redirect_url' => $intendedUrl,
                    'message'      => 'Signed in successfully! Redirecting...',
                ]);
            }

            return redirect($intendedUrl);
        }

        $this->loginThrottle->failed($account, $request->login_id, $request->ip());

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => 'The password you entered is incorrect. Please try again.',
            ], 422);
        }

        return back()->withErrors([
            'login_id' => 'The provided credentials do not match our records.',
        ])->onlyInput('login_id');
    }

    public function sendLoginOtp(Request $request)
    {
        $request->validate([
            'login_id' => ['required', 'string'],
        ]);

        $login_type = filter_var($request->login_id, FILTER_VALIDATE_EMAIL) ? 'email' : 'mobile';
        
        $user = \App\Models\User::where($login_type, $request->login_id)->first();
        if (!$user) {
            if (class_exists(\App\Models\UserActivityLog::class)) {
                \App\Models\UserActivityLog::record(
                    action: 'otp_failed',
                    description: 'Failed OTP request: No user account found with ' . $login_type . ' ' . $request->login_id,
                    status: 'failed',
                    user: null,
                    identifier: $request->login_id,
                    failureReason: 'user_not_found',
                    actionCategory: 'auth'
                );
            }
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'The provided credentials do not match our records.',
                ], 404);
            }
            return back()->withErrors(['login_id' => 'The provided credentials do not match our records.'])->onlyInput('login_id');
        }

        if ($wait = $this->otpService->secondsUntilResend($user)) {
            $message = OtpService::waitMessage($wait);

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $message], 429);
            }

            return back()->withErrors(['login_id' => $message])->onlyInput('login_id');
        }

        $otp = $this->otpService->issue($user);

        try {
            \Illuminate\Support\Facades\Mail::to($user->email)->send(new \App\Mail\RegistrationOtpMail($otp));
            if (class_exists(\App\Models\UserActivityLog::class)) {
                \App\Models\UserActivityLog::record(
                    action: 'otp_requested',
                    description: '6-digit login OTP code generated and sent to ' . $user->email,
                    status: 'info',
                    user: $user,
                    identifier: $user->email,
                    actionCategory: 'auth'
                );
            }
        } catch (\Exception $e) {
            if (class_exists(\App\Models\UserActivityLog::class)) {
                \App\Models\UserActivityLog::record(
                    action: 'otp_failed',
                    description: 'Failed sending login OTP to ' . $user->email . ': ' . $e->getMessage(),
                    status: 'failed',
                    user: $user,
                    identifier: $user->email,
                    failureReason: 'mail_failed',
                    actionCategory: 'auth'
                );
            }
            \Illuminate\Support\Facades\Log::warning('OTP Mail Error: ' . $e->getMessage());
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to send email OTP. Please check mail settings or sign in with your password.',
                ], 500);
            }
            return back()->withErrors(['login_id' => 'Error sending OTP. Please check your Mail configuration.']);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'email'   => $user->email,
                'message' => 'A 6-digit login OTP has been sent to ' . $user->email,
            ]);
        }

        return redirect()->route('otp.verify.form', ['email' => $user->email])
            ->with('success', 'An OTP has been sent to your email.');
    }

    public function verifyLoginOtp(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'otp'   => ['required', 'string', 'size:6'],
        ]);

        $user = \App\Models\User::where('email', $request->email)->first();

        // Check if OTP matches and is not expired
        if ($this->otpService->verify($user, $request->otp)) {
            if ($user->isDeactivatedStaff()) {
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => \App\Models\User::DEACTIVATED_MESSAGE], 403);
                }

                return redirect()->route('login')->withErrors(['login_id' => \App\Models\User::DEACTIVATED_MESSAGE]);
            }

            $user->update(['is_active' => true]);

            Auth::login($user, $request->boolean('remember', true));
            $request->session()->regenerate();

            if (class_exists(\App\Models\UserActivityLog::class)) {
                \App\Models\UserActivityLog::record(
                    action: 'otp_verified',
                    description: 'Successfully verified 6-digit login OTP for ' . $user->email,
                    status: 'success',
                    user: $user,
                    identifier: $user->email,
                    actionCategory: 'auth'
                );
            }

            if ($user->hasRole('mufti') || $user->hasRole('admin')) {
                \App\Models\FatwaActivityLog::log(
                    null,
                    'otp_login',
                    'Mufti ' . $user->name . ' Logged in using OTP',
                    'bi-shield-check',
                    'success',
                    'Mufti ' . $user->name . ' logged in using 6-digit OTP verification @ ' . now()->format('h:i A : d-m-Y'),
                    $user->id
                );
            }

            $defaultUrl = $this->redirectBasedOnRoleUrl($user);
            $intendedUrl = session()->pull('url.intended', $defaultUrl);
            if (str_contains($intendedUrl, '/api/') || str_contains($intendedUrl, '.json')) {
                $intendedUrl = $defaultUrl;
            }

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success'      => true,
                    'redirect_url' => $intendedUrl,
                    'message'      => 'Code verified successfully! Redirecting...',
                ]);
            }

            return redirect($intendedUrl)->with('success', 'Logged in successfully!');
        }

        if (class_exists(\App\Models\UserActivityLog::class)) {
            \App\Models\UserActivityLog::record(
                action: 'otp_failed',
                description: 'Invalid or expired 6-digit OTP code entered for ' . $request->email,
                status: 'failed',
                user: $user,
                identifier: $request->email,
                failureReason: 'invalid_otp',
                actionCategory: 'auth'
            );
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or expired 6-digit OTP code. Please check and try again.',
            ], 422);
        }

        return back()->withErrors(['otp' => 'Invalid or expired OTP. Please try again.']);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    }

    protected function redirectBasedOnRoleUrl($user)
    {
        if ($user->hasRole('admin')) {
            return route('admin.dashboard');
        }
        if ($user->hasRole('mufti')) {
            return route('mufti.dashboard');
        }
        return route('user.dashboard');
    }
}
