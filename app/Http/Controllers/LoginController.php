<?php

namespace App\Http\Controllers;

use App\Models\Pengguna;
use App\Support\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Akun tersimpan di database masing-masing cabang. Cabang tempat akun ditemukan menjadi satu-satunya cabang yang bisa dibuka,
 * kecuali akun pimpinan yang bisa pindah cabang setelah login.
 */
class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login', [
            'needsFirstUser' => Branch::run($this->firstBranch(), fn () => Pengguna::query()->doesntExist()),
            'branchChoices' => collect(session('pilihan_cabang', []))->mapWithKeys(fn (string $code) => [$code => Branch::all()[$code]['nama'] ?? $code])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
            'cabang' => ['nullable', 'string'],
        ]);

        $matches = $this->findAccounts($credentials['username'], $credentials['password'], $credentials['cabang'] ?? null);

        if ($matches->isEmpty()) {
            throw ValidationException::withMessages(['username' => 'Username atau password salah, atau akun tidak aktif.']);
        }

        if ($matches->count() > 1) {
            return back()
                ->withInput($request->only('username'))
                ->with('pilihan_cabang', $matches->keys()->all())
                ->withErrors(['cabang' => 'Akun ini terdaftar di beberapa cabang. Pilih cabang yang mau dibuka, lalu masukkan kata sandi lagi.']);
        }

        return $this->login($request, $matches->first(), $matches->keys()->first());
    }

    /**
     * Hanya bisa dipakai selama cabang pertama belum punya pengguna sama sekali.
     */
    public function storeFirstUser(Request $request): RedirectResponse
    {
        $code = $this->firstBranch();
        abort_unless(Branch::run($code, fn () => Pengguna::query()->doesntExist()), 403);

        $data = $request->validate([
            'real_name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = Branch::run($code, fn () => Pengguna::query()->create([
            'id' => 1,
            'real_name' => $data['real_name'],
            'username' => $data['username'],
            'password' => Hash::make($data['password']),
            'hak' => 'superadmin',
            'status' => '1',
        ]));

        return $this->login($request, $user, $code);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Akun aktif dengan username dan kata sandi ini di setiap cabang. Cabang yang databasenya tidak bisa dibuka dilewati.
     *
     * @return Collection<string, Pengguna>
     */
    private function findAccounts(string $username, string $password, ?string $branch): Collection
    {
        return collect(Branch::all())
            ->keys()
            ->when(Branch::exists($branch), fn (Collection $codes) => $codes->intersect([$branch]))
            ->mapWithKeys(fn (string $code) => [$code => rescue(fn () => Branch::run($code, fn () => Pengguna::query()
                ->where('username', $username)
                ->where('status', '1')
                ->get()
                ->first(fn (Pengguna $user) => $user->hasPassword($password))))])
            ->filter();
    }

    private function login(Request $request, Pengguna $user, string $branch): RedirectResponse
    {
        Branch::use($branch);
        Auth::login($user);
        $request->session()->regenerate();
        // Pimpinan mulai dari Konsolidasi (gabungan semua cabang)
        $request->session()->put(['cabang' => $user->isExecutive() ? Branch::CONSOLIDATED : $branch, 'cabang_akun' => $branch]);
        $request->session()->put('akses_terakhir', $user->user_lastlogin?->translatedFormat('d M Y'));
        $user->update(['user_lastlogin' => today()]);

        return redirect()->intended(route('dashboard'));
    }

    private function firstBranch(): string
    {
        return array_key_first(Branch::all());
    }
}
