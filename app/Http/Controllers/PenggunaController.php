<?php

namespace App\Http\Controllers;

use App\Models\Pengguna;
use App\Support\LegacyTable;
use App\Support\TableBrowser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PenggunaController extends Controller
{
    public function index(): View
    {
        return view('pengguna.index', [
            'rows' => TableBrowser::paginate(
                DB::table('t_user')->select(['id', 'username', 'real_name', 'hak', 'status', 'user_lastlogin']),
                ['username', 'real_name'],
                ['username', 'real_name', 'hak', 'user_lastlogin'],
                'username',
            ),
        ]);
    }

    public function create(): View
    {
        return view('pengguna.form', ['user' => new Pengguna(['status' => '1', 'hak' => 'User'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(fn () => Pengguna::query()->create(['id' => LegacyTable::nextId('t_user', 'id')] + $data));

        return redirect()->route('pengguna.index')->with('sukses', 'Pengguna ditambahkan.');
    }

    public function edit(Pengguna $pengguna): View
    {
        return view('pengguna.form', ['user' => $pengguna]);
    }

    public function update(Request $request, Pengguna $pengguna): RedirectResponse
    {
        $data = $this->validated($request, $pengguna);

        if ($pengguna->is($request->user()) && ($data['status'] !== '1' || $data['hak'] === 'User')) {
            return back()->withErrors(['hak' => 'Anda tidak bisa menonaktifkan atau menurunkan hak akses akun sendiri.'])->withInput();
        }

        $pengguna->update($data);

        return redirect()->route('pengguna.index')->with('sukses', 'Pengguna diperbarui.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Pengguna $user = null): array
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50', Rule::unique('t_user', 'username')->ignore($user?->id)],
            'real_name' => ['required', 'string', 'max:100'],
            'hak' => ['required', Rule::in(Pengguna::ROLES)],
            'status' => ['required', Rule::in(['0', '1'])],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ]);

        $data['password'] = filled($data['password'] ?? null) ? Hash::make($data['password']) : $user->password;

        return $data + ['tgl_update' => now(), 'user_update' => $request->user()->username];
    }
}
