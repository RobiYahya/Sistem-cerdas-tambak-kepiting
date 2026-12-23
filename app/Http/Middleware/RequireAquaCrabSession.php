<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAquaCrabSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $role = $user?->aquaCrabRole();
        if ($role !== null) {
            $request->session()->put([
                'is_logged_in' => true,
                'user_role' => $role,
                'username' => $user->name,
                'user_email' => $user->email,
            ]);

            $response = $next($request);
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        }

        $request->session()->forget(['is_logged_in', 'user_role', 'username', 'user_email', 'selected_device_id']);

        if ($request->expectsJson()) {
            return response()->json(['ok' => false], 401);
        }

        return $request->isMethod('GET')
            ? redirect()->guest(route('login'))
            : redirect()->route('login');
    }
}
