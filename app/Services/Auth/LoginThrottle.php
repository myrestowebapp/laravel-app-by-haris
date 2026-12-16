<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limits password guessing on the web login and the mobile app logins.
 */
class LoginThrottle
{
    /** Seconds the caller has to wait, 0 if an attempt is allowed. */
    public function blockedFor(?User $user, string $identifier, ?string $ip): int
    {
        $pair = $this->pairKey($user, $identifier, $ip);
        $account = $this->accountKey($user, $identifier);

        if (RateLimiter::tooManyAttempts($pair, config('security.login.max_attempts', 5))) {
            return max(1, RateLimiter::availableIn($pair));
        }

        if (RateLimiter::tooManyAttempts($account, config('security.login.max_attempts_hourly', 30))) {
            return max(1, RateLimiter::availableIn($account));
        }

        return 0;
    }

    public function failed(?User $user, string $identifier, ?string $ip): void
    {
        RateLimiter::hit($this->pairKey($user, $identifier, $ip), config('security.login.decay_seconds', 60));
        RateLimiter::hit($this->accountKey($user, $identifier), 3600);
    }

    public function succeeded(?User $user, string $identifier, ?string $ip): void
    {
        RateLimiter::clear($this->pairKey($user, $identifier, $ip));
    }

    public static function message(int $seconds): string
    {
        return $seconds < 120
            ? "Too many sign-in attempts. Please try again in {$seconds} seconds."
            : 'Too many sign-in attempts. Please try again in ' . (int) ceil($seconds / 60) . ' minutes, or sign in with an email OTP.';
    }

    /** Keyed by user id: MySQL matches "Ádmin@x" to "admin@x", so the typed text is not a safe key. */
    private function accountKey(?User $user, string $identifier): string
    {
        return 'login:' . ($user ? 'u' . $user->id : 'x' . sha1(mb_strtolower(trim($identifier))));
    }

    private function pairKey(?User $user, string $identifier, ?string $ip): string
    {
        return $this->accountKey($user, $identifier) . '|' . $ip;
    }
}
