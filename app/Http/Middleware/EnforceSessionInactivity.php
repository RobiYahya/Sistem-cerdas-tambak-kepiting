<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionInactivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');

        // Old "remember me" cookies must not reopen an expired session.
        $cookie = $guard->getRecallerName();
        if ($request->cookies->has($cookie)) {
            $request->cookies->remove($cookie);
            Cookie::queue(Cookie::forget($cookie));
        }

        $session = $request->session();
        if ($guard->check()) {
            $now = now()->timestamp;
            $last = $session->get('last_user_activity');
            // Automatic sensor polling must not keep an unattended session alive.
            $polling = $request->routeIs('dashboard.telemetry', 'prototype.telemetry', 'perangkat.status');

            if ($last !== null && $now - $last >= config('session.lifetime') * 60) {
                $guard->logoutCurrentDevice();
                $session->invalidate();
                $session->regenerateToken();
            } elseif ($last === null || ! $polling) {
                $session->put('last_user_activity', $now);
            }
        }

        return $next($request);
    }
}
