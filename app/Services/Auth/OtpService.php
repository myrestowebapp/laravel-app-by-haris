<?php

namespace App\Services\Auth;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Issues and checks the 6-digit codes stored on the users table.
 *
 * Every flow (web, user app, mufti app, registration, password reset) shares the
 * same code, so the attempt limits have to be shared as well.
 */
class OtpService
{
    /**
     * Seconds to wait before another code may be sent to this user, 0 if allowed now.
     */
    public function secondsUntilResend(User $user): int
    {
        if (RateLimiter::tooManyAttempts($this->cooldownKey($user), 1)) {
            return max(1, RateLimiter::availableIn($this->cooldownKey($user)));
        }

        if (RateLimiter::tooManyAttempts($this->dailyKey($user), config('security.otp.max_sends_daily', 15))) {
            return max(1, RateLimiter::availableIn($this->dailyKey($user)));
        }

        return 0;
    }

    /**
     * Create a new code for the user. Any earlier code stops working.
     */
    public function issue(User $user): string
    {
        $otp = (string) random_int(100000, 999999);

        $this->store($user, $otp, now()->addMinutes(config('security.otp.expires_minutes', 15)));

        RateLimiter::clear($this->failureKey($user));
        RateLimiter::hit($this->cooldownKey($user), config('security.otp.resend_cooldown', 45));
        RateLimiter::hit($this->dailyKey($user), 86400);

        return $otp;
    }

    /**
     * Check a submitted code. A correct code is consumed; too many wrong ones destroy it.
     */
    public function verify(?User $user, mixed $submitted): bool
    {
        if (!$user || !is_scalar($submitted) || empty($user->otp) || empty($user->otp_expires_at)) {
            return false;
        }

        $maxAttempts = config('security.otp.max_attempts', 5);

        if (RateLimiter::tooManyAttempts($this->failureKey($user), $maxAttempts)
            || Carbon::parse($user->otp_expires_at)->isPast()) {
            return false;
        }

        if (hash_equals((string) $user->otp, trim((string) $submitted))) {
            $this->store($user, null, null);
            RateLimiter::clear($this->failureKey($user));

            return true;
        }

        if (RateLimiter::hit($this->failureKey($user), 3600) >= $maxAttempts) {
            $this->store($user, null, null);
        }

        return false;
    }

    public static function waitMessage(int $seconds): string
    {
        return $seconds < 120
            ? "Please wait {$seconds} seconds before requesting another code."
            : 'Too many codes have been requested for this account. Please try again later.';
    }

    /** Saved without model events: an OTP is no reason to flush the site cache. */
    private function store(User $user, ?string $otp, ?Carbon $expiresAt): void
    {
        $user->forceFill(['otp' => $otp, 'otp_expires_at' => $expiresAt])->saveQuietly();
    }

    private function failureKey(User $user): string
    {
        return 'otp-failures:' . $user->id;
    }

    private function cooldownKey(User $user): string
    {
        return 'otp-cooldown:' . $user->id;
    }

    private function dailyKey(User $user): string
    {
        return 'otp-daily:' . $user->id;
    }
}
