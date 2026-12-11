<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out an account that is no longer active. Logging in already refuses an
 * inactive account; this also ends sessions that were open when an administrator
 * deactivated it (including devices kept signed in with "Remember me").
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->status !== 'active') {
            log_activity($user->user_id, 'logout', 'Signed out: the account is no longer active');
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = __('Your account has been deactivated. Please contact the AWAS administrator.');
            return $request->expectsJson()
                ? response()->json(['error' => $message], 401)
                : redirect()->route('login')->with('error', $message);
        }

        return $next($request);
    }
}
