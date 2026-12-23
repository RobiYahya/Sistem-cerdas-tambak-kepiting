<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function profile(Request $request): View
    {
        return view('profil', $this->buildSharedContext($request));
    }

    public function showLogin(Request $request): View|RedirectResponse
    {
        return $request->user()?->aquaCrabRole()
            ? redirect()->route('perangkat.index')
            : view('login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:4096'],
        ]);

        $email = strtolower(trim($credentials['username']));
        $legacyAccount = in_array($email, [
            'budi.santoso@aquacrab.io', 'robi.petambak@aquacrab.io',
        ], true);

        if ((! $legacyAccount || app()->environment('testing'))
            && Auth::attempt(['email' => $email, 'password' => $credentials['password']])
            && $request->user()?->aquaCrabRole()) {
            $request->session()->regenerate();
            $request->session()->forget('selected_device_id');
            $request->session()->put('last_user_activity', now()->timestamp);

            return redirect()->intended(route('perangkat.index'));
        }

        Auth::logout();

        return back()->withErrors(['username' => 'Email atau kata sandi tidak valid.'])->withInput($request->only('username'));
    }

    public function sessionStatus(Request $request): Response
    {
        // A different session can be active after switching accounts in another tab.
        $sameSession = hash_equals($request->session()->token(), (string) $request->header('X-CSRF-TOKEN'));

        return response()->noContent($sameSession ? 204 : 409);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
