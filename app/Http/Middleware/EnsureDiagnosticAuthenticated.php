<?php

namespace App\Http\Middleware;

use App\Services\SystemHealth\DiagnosticAuthService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureDiagnosticAuthenticated
{
    protected DiagnosticAuthService $authService;

    public function __construct(DiagnosticAuthService $authService)
    {
        $this->authService = $authService;
    }

    /**
     * Check if the currently authenticated Laravel user is an Admin.
     * Authenticated Admins bypass the OTP/developer verification layer.
     */
    protected function isAuthenticatedAdmin(): bool
    {
        if (!Auth::check()) {
            return false;
        }

        $user = Auth::user();

        // Support both hasRole() method and direct role relationship
        if (method_exists($user, 'hasRole')) {
            return $user->hasRole('admin');
        }

        return strtolower(trim($user->role?->name ?? '')) === 'admin';
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // ── Admin Shortcut: Authenticated Admins bypass OTP verification ──────
        // If the user is already logged in as an Admin through the platform's
        // standard auth system, grant direct access without the OTP layer.
        if ($this->isAuthenticatedAdmin()) {
            /** @var Response $response */
            $response = $next($request);
            return $this->applySecurityHeaders($response);
        }

        // ── Block Logged-in Non-Admin Users (Muftis, Questioners, etc.) ───────
        if (Auth::check()) {
            if ($request->expectsJson() || $request->is('*/api/*') || $request->is('api/*')) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Unauthorized. Administrative diagnostic access is restricted to Administrators.',
                ], 403)->header('Cache-Control', 'no-store, no-cache, must-revalidate');
            }

            return redirect()->route('admin.dashboard')
                ->with('error', 'Access Denied: Administrative diagnostic access is restricted to Administrators.');
        }

        // ── Fallback: Developer OTP / Diagnostic Session ──────────────────────
        if (!$this->authService->isAuthenticated($request)) {
            if ($request->expectsJson() || $request->is('*/api/*') || $request->is('api/*')) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Diagnostic authentication required. Please verify access at /system-health.',
                ], 401)->header('Cache-Control', 'no-store, no-cache, must-revalidate');
            }

            return redirect()->route('system_health.index')
                ->with('error', 'Authentication required to access System Health & Diagnostics.');
        }

        /** @var Response $response */
        $response = $next($request);
        return $this->applySecurityHeaders($response);
    }

    /**
     * Enforce strict security headers preventing CDN / browser caching of diagnostic metrics
     */
    protected function applySecurityHeaders(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, post-check=0, pre-check=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        return $response;
    }
}

