<?php

namespace App\Http\Controllers;

use App\Models\Pengguna;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login', ['needsFirstUser' => Pengguna::query()->doesntExist()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = Pengguna::query()->where('username', $credentials['username'])->where('status', '1')->first();

        if (! $user?->hasPassword($credentials['password'])) {
            throw ValidationException::withMessages(['username' => 'Username atau password salah, atau akun tidak aktif.']);
        }

        return $this->login($request, $user);
    }

    /**
     * Hanya bisa dipakai selama belum ada pengguna sama sekali.
     */
    public function storeFirstUser(Request $request): RedirectResponse
    {
        abort_unless(Pengguna::query()->doesntExist(), 403);

        $data = $request->validate([
            'real_name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        return $this->login($request, Pengguna::query()->create([
            'id' => 1,
            'real_name' => $data['real_name'],
            'username' => $data['username'],
            'password' => Hash::make($data['password']),
            'hak' => 'superadmin',
            'status' => '1',
        ]));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function login(Request $request, Pengguna $user): RedirectResponse
    {
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('akses_terakhir', $user->user_lastlogin?->translatedFormat('d M Y'));
        $user->update(['user_lastlogin' => today()]);

        return redirect()->intended(route('dashboard'));
    }
}
