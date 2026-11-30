<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (session('is_logged_in', false)) {
            return redirect()->route('dashboard');
        }

        return view('login');
    }

    public function login(Request $request)
    {
        $username = strtolower(trim((string) $request->input('username', '')));
        $role = session('user_role', 'teknisi');

        if ($username !== '') {
            if (str_contains($username, 'nelayan') || str_contains($username, 'robi') || str_contains($username, 'petambak')) {
                $role = 'nelayan';
            } elseif (str_contains($username, 'admin') || str_contains($username, 'teknisi') || str_contains($username, 'operator')) {
                $role = 'teknisi';
            }
        }

        session([
            'is_logged_in' => true,
            'user_role'    => $role,
            'username'     => $username ?: ($role === 'teknisi' ? 'operator_tambak' : 'pak_robi_nelayan'),
            'has_device'   => true,
        ]);

        return redirect()->route('dashboard');
    }

    public function switchRole(Request $request)
    {
        $currentRole = session('user_role', 'teknisi');
        $newRole = ($currentRole === 'teknisi') ? 'nelayan' : 'teknisi';

        session([
            'user_role' => $newRole,
            'username'  => $newRole === 'teknisi' ? 'operator_tambak' : 'pak_robi_nelayan',
        ]);

        $roleLabel = ($newRole === 'teknisi') ? 'Teknisi / Admin' : 'Nelayan (Pembudidaya)';

        return redirect()->back()->with('pesan_sukses', "Beralih peran menjadi {$roleLabel}. Menu dan hak akses telah disesuaikan.");
    }

    public function logout()
    {
        session()->flush();

        return redirect()->route('login');
    }
}
