<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The mufti mobile API is for active muftis, verifiers and admins only.
 * A valid token alone is not enough: questioners hold Sanctum tokens too.
 */
class EnsureMuftiApiAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !($user->hasRole(['mufti', 'admin']) || $user->can_check_approve)) {
            return $this->deny('Access restricted: Only verified Muftis can use the Scholar Portal.');
        }

        if ($user->is_active === false) {
            return $this->deny('Your scholar account is currently deactivated. Please contact administration.');
        }

        return $next($request);
    }

    private function deny(string $message): Response
    {
        return response()->json(['status' => 'error', 'success' => false, 'message' => $message], 403);
    }
}
