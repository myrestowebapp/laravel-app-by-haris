<?php

namespace App\Http\Controllers\Api\Mufti;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Mail\RegistrationOtpMail;
use App\Services\Auth\LoginThrottle;
use App\Services\Auth\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class MuftiAuthApiController extends Controller
{
    public function __construct(private OtpService $otpService, private LoginThrottle $loginThrottle)
    {
    }

    private function isMufti(User $user): bool
    {
        return $user->hasRole('mufti') || $user->can_check_approve == 1;
    }

    /**
     * STEP 1: Send OTP to Mufti Email
     */
    public function sendOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 'error',
                'success' => false,
                'message' => 'Please enter a valid official email address.'
            ], 422);
        }

        $email = strtolower(trim($request->email));

        // 1. Locate Scholar User
        $user = User::where('email', $email)->first();

        if (!$user) {
            return response()->json([
                'status'  => 'error',
                'success' => false,
                'message' => 'Scholar account with this email was not found in our records.'
            ], 404);
        }

        // 2. Strict Role Enforcement: Only Mufti Role
        if (!$this->isMufti($user)) {
            return response()->json([
                'status'  => 'error',
                'success' => false,
                'message' => 'Access restricted: Only verified Muftis can log in to the Scholar Portal.'
            ], 403);
        }

        // 3. Deactivated account check
        if (isset($user->is_active) && !$user->is_active) {
            return response()->json([
                'status'  => 'error',
                'success' => false,
                'message' => 'Your scholar account is currently deactivated. Please contact administration.'
            ], 403);
        }

        // 4. Generate 6-Digit Secure Numeric OTP
        if ($wait = $this->otpService->secondsUntilResend($user)) {
            return response()->json([
                'status'  => 'error',
                'success' => false,
                'message' => OtpService::waitMessage($wait)
            ], 429);
        }

        $otp = $this->otpService->issue($user);

        // 5. Send OTP via Email
        try {
            if (class_exists(RegistrationOtpMail::class)) {
                Mail::to($user->email)->send(new RegistrationOtpMail($otp));
            } else {
                Mail::raw("Assalamu Alaikum wa Rahmatullah {$user->name},\n\nYour 6-digit verification code to sign in to the Darul Ifta Kauzariyya Scholar Portal is:\n\n{$otp}\n\nThis code will expire in 15 minutes.\n\nDarul Ifta Kauzariyya Security Team", function ($message) use ($user, $otp) {
                    $message->to($user->email)
                            ->subject("Darul Ifta Scholar Portal - OTP Code: {$otp}");
                });
            }
        } catch (\Exception $e) {
            Log::error('Mufti OTP Mail dispatch error: ' . $e->getMessage());
            try {
                Mail::raw("Assalamu Alaikum wa Rahmatullah {$user->name},\n\nYour verification code is: {$otp}", function ($msg) use ($user, $otp) {
                    $msg->to($user->email)->subject("Verification OTP: {$otp}");
                });
            } catch (\Exception $ex) {
                Log::error('Raw mail fallback failed: ' . $ex->getMessage());
            }
        }

        // 6. Return response with scholar profile preview for Step 2 UI
        return response()->json([
            'status'  => 'success',
            'success' => true,
            'message' => 'A 6-digit verification code has been dispatched to your official email.',
            'scholar' => [
                'id'                 => $user->id,
                'name'               => $user->name,
                'email'              => $user->email,
                'mobile'             => $user->mobile,
                'role'               => 'mufti',
                'can_check_approve'  => (bool)($user->can_check_approve ?? false),
                'avatar'             => $user->avatar ? asset($user->avatar) : null,
                'country'            => $user->country ?? 'Darul Ifta Academic Faculty',
                'is_active'          => (bool)($user->is_active ?? true),
            ]
        ]);
    }

    /**
     * STEP 2 & 3: Verify OTP & Issue Token
     */
    public function verifyOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'otp'   => 'required|string|min:4|max:10',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 'error',
                'success' => false,
                'message' => 'Please provide a valid email and 6-digit OTP code.'
            ], 422);
        }

        $email = strtolower(trim($request->email));
        $submittedOtp = trim($request->otp);

        $user = User::where('email', $email)->first();

        if (!$user) {
            return response()->json([
                'status'  => 'error',
                'success' => false,
                'message' => 'Scholar account not found.'
            ], 404);
        }

        // A code requested on the website must not open the Scholar Portal for other roles
        if (!$this->isMufti($user) || $user->is_active === false) {
            return response()->json([
                'status'  => 'error',
                'success' => false,
                'message' => 'Access restricted: Only active, verified Muftis can log in to the Scholar Portal.'
            ], 403);
        }

        if (!$this->otpService->verify($user, $submittedOtp)) {
            return response()->json([
                'status'  => 'error',
                'success' => false,
                'message' => 'Invalid or expired verification code. Please check and try again.'
            ], 401);
        }

        if (method_exists($user, 'recordLogin')) {
            $user->recordLogin();
        }

        // Generate Sanctum Bearer Token
        $token = $user->createToken('mufti-mobile-token')->plainTextToken;

        return response()->json([
            'status'  => 'success',
            'success' => true,
            'message' => 'Authentication successful. Welcome to the Scholar Command Center.',
            'token'   => $token,
            'user'    => [
                'id'                 => $user->id,
                'name'               => $user->name,
                'email'              => $user->email,
                'mobile'             => $user->mobile,
                'role'               => 'mufti',
                'can_check_approve'  => (bool)($user->can_check_approve ?? false),
                'avatar'             => $user->avatar ? asset($user->avatar) : null,
                'country'            => $user->country ?? 'Darul Ifta Academic Faculty',
                'is_active'          => (bool)($user->is_active ?? true),
            ]
        ]);
    }

    /**
     * Legacy Password Login (Backward Compatibility)
     */
    public function login(Request $request)
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)->first();

        if ($wait = $this->loginThrottle->blockedFor($user, $request->email, $request->ip())) {
            return response()->json(['status' => 'error', 'message' => LoginThrottle::message($wait)], 429);
        }

        if (!$user || !Hash::check($request->password, $user->password)) {
            $this->loginThrottle->failed($user, $request->email, $request->ip());

            return response()->json([
                'status'  => 'error',
                'message' => 'Invalid official scholar credentials provided.'
            ], 401);
        }

        if (isset($user->is_active) && !$user->is_active) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Your scholar account is currently deactivated. Please contact administration.'
            ], 403);
        }

        if (!$this->isMufti($user)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Access restricted: Only verified Muftis can log in to the Scholar Portal.'
            ], 403);
        }

        $this->loginThrottle->succeeded($user, $request->email, $request->ip());

        $token = $user->createToken('mufti-mobile-token')->plainTextToken;

        return response()->json([
            'status'  => 'success',
            'message' => 'Welcome to the Scholar Command Center',
            'token'   => $token,
            'user'    => [
                'id'                 => $user->id,
                'name'               => $user->name,
                'email'              => $user->email,
                'mobile'             => $user->mobile,
                'role'               => $user->role ?? 'mufti',
                'can_check_approve'  => (bool)($user->can_check_approve ?? false),
                'avatar'             => $user->avatar ? asset($user->avatar) : null,
                'country'            => $user->country ?? 'Global Scholar',
                'is_active'          => (bool)($user->is_active ?? true),
            ]
        ]);
    }

    /**
     * Scholar Session Status & Token Verification
     */
    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'status' => 'success',
            'data'   => [
                'id'                 => $user->id,
                'name'               => $user->name,
                'email'              => $user->email,
                'mobile'             => $user->mobile,
                'role'               => $user->role ?? 'mufti',
                'can_check_approve'  => (bool)($user->can_check_approve ?? false),
                'avatar'             => $user->avatar ? asset($user->avatar) : null,
                'country'            => $user->country ?? 'Global Scholar',
                'is_active'          => (bool)($user->is_active ?? true),
            ]
        ]);
    }

    /**
     * Scholar Logout
     */
    public function logout(Request $request)
    {
        if ($request->user()) {
            $request->user()->currentAccessToken()->delete();
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Successfully logged out from Scholar Portal.'
        ]);
    }
}
