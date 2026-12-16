<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OtpVerificationController extends Controller
{
    public function showVerifyForm(Request $request)
    {
        $email = $request->query('email');
        if (!$email) {
            return redirect()->route('login');
        }
        return view('auth.verify-otp', compact('email'));
    }

    public function verify(Request $request, OtpService $otpService)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
            'otp' => 'required|numeric'
        ]);

        $user = User::where('email', $request->email)->first();

        // Check if OTP matches and is not expired
        if ($otpService->verify($user, $request->otp)) {
            if ($user->isDeactivatedStaff()) {
                return redirect()->route('login')->withErrors(['login_id' => User::DEACTIVATED_MESSAGE]);
            }

            // Activate user
            $user->update(['is_active' => true]);

            Auth::login($user);

            // Redirect based on role, respecting intended URLs
            if ($user->hasRole('admin')) {
                return redirect()->intended(route('admin.dashboard'))->with('success', 'Account verified successfully!');
            }
            if ($user->hasRole('mufti')) {
                return redirect()->intended(route('mufti.dashboard'))->with('success', 'Account verified successfully!');
            }
            return redirect()->intended(route('user.dashboard'))->with('success', 'Account verified successfully!');
        }

        return back()->withErrors(['otp' => 'Invalid or expired OTP. Please try again.']);
    }
}
