<?php

namespace App\Http\Controllers;

use App\Models\Pengguna;
use App\Support\Branch;
use App\Support\LegacyTable;
use App\Support\TableBrowser;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Akun pengguna. Admin cabang mengatur akun cabangnya; pimpinan di Konsolidasi mengatur akun semua cabang sekaligus.
 */
class PenggunaController extends Controller
{
    private const SORTABLE = ['username', 'real_name', 'hak', 'user_lastlogin'];

    public function index(Request $request): View
    {
        return view('pengguna.index', [
            'rows' => Branch::isConsolidated()
                ? $this->allBranchAccounts($request)
                : TableBrowser::paginate($this->accounts($request), ['username', 'real_name'], self::SORTABLE, 'username'),
            'isConsolidated' => Branch::isConsolidated(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('pengguna.form', [
            'user' => new Pengguna(['status' => '1', 'hak' => 'User']),
            'roles' => $this->roles(),
            'branch' => Branch::exists($request->query('cabang')) ? $request->query('cabang') : null,
            'isConsolidated' => Branch::isConsolidated(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $branch = $this->targetBranch($request);

        $this->inBranch($branch, function () use ($request) {
            $data = $this->validated($request);

            DB::transaction(fn () => Pengguna::query()->create(['id' => LegacyTable::nextId('t_user', 'id')] + $data));
        });

        return redirect()->route('pengguna.index')->with('sukses', 'Pengguna ditambahkan'.($branch ? ' di cabang '.Branch::name($branch) : '').'.');
    }

    public function edit(Request $request, int $pengguna): View
    {
        $branch = $this->targetBranch($request);
        $user = $this->findUser($request, $branch, $pengguna);

        return view('pengguna.form', ['user' => $user, 'roles' => $this->roles(), 'branch' => $branch, 'isConsolidated' => Branch::isConsolidated()]);
    }

    public function update(Request $request, int $pengguna): RedirectResponse
    {
        $branch = $this->targetBranch($request);
        $user = $this->findUser($request, $branch, $pengguna);
        $data = $this->inBranch($branch, fn () => $this->validated($request, $user));

        if ($user->is($request->user()) && ($data['status'] !== '1' || $data['hak'] !== $user->hak)) {
            return back()->withErrors(['hak' => 'Anda tidak bisa menonaktifkan atau menurunkan hak akses akun sendiri.'])->withInput();
        }

        $user->update($data);

        return redirect()->route('pengguna.index')->with('sukses', 'Pengguna diperbarui.');
    }

    /**
     * Akun di database cabang yang sedang dipakai. Akun pimpinan tidak terlihat oleh admin cabang.
     */
    private function accounts(Request $request): Builder
    {
        return DB::table('t_user')
            ->select(['id', 'username', 'real_name', 'hak', 'status', 'user_lastlogin'])
            ->unless($request->user()->isExecutive(), fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('hak')->orWhere('hak', '!=', Pengguna::EXECUTIVE)));
    }

    /**
     * Akun semua cabang dalam satu daftar, dengan cari, urut, dan halaman seperti daftar lain.
     */
    private function allBranchAccounts(Request $request): LengthAwarePaginator
    {
        $search = mb_strtolower($request->string('cari')->trim()->value());
        $sort = in_array($request->query('urut'), [...self::SORTABLE, 'cabang'], true) ? $request->query('urut') : null;
        $perPage = $request->boolean('ekspor') ? PHP_INT_MAX : (in_array($request->integer('tampil'), [10, 25, 50, 100], true) ? $request->integer('tampil') : 25);
        $page = max($request->integer('page', 1), 1);

        $rows = Branch::each(fn (string $code) => $this->accounts($request)->orderBy('username')->get()->each(fn (object $row) => $row->cabang = $code))
            ->filter()
            ->flatten(1)
            ->when($search !== '', fn ($rows) => $rows->filter(fn (object $row) => str_contains(mb_strtolower($row->username.' '.$row->real_name.' '.Branch::name($row->cabang)), $search)))
            ->when($sort, fn ($rows) => $rows->sortBy(fn (object $row) => mb_strtolower((string) $row->{$sort}), SORT_NATURAL, $request->query('arah') === 'desc'))
            ->values();

        return new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page, ['path' => $request->url(), 'query' => $request->query()]);
    }

    /**
     * Cabang akun yang ditambah/diubah. Hanya di Konsolidasi cabangnya dipilih; selain itu cabang yang sedang dibuka.
     */
    private function targetBranch(Request $request): ?string
    {
        if (! Branch::isConsolidated()) {
            return null;
        }

        return $request->validate(['cabang' => ['required', Rule::in(array_keys(Branch::all()))]], ['cabang.required' => 'Pilih cabang akun ini.'])['cabang'];
    }

    private function findUser(Request $request, ?string $branch, int $id): Pengguna
    {
        $user = $this->inBranch($branch, fn () => Pengguna::query()->findOrFail($id));
        abort_if($user->isExecutive() && ! $request->user()->isExecutive(), 403);

        return $user;
    }

    /**
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    private function inBranch(?string $branch, callable $callback): mixed
    {
        return $branch ? Branch::run($branch, $callback) : $callback();
    }

    /**
     * Hak akses yang boleh diberikan. Akun pimpinan hanya bisa dibuat oleh pimpinan.
     *
     * @return array<string, string>
     */
    private function roles(): array
    {
        $roles = array_combine(Pengguna::ROLES, Pengguna::ROLES);

        return request()->user()->isExecutive() ? $roles + [Pengguna::EXECUTIVE => 'direksi (pimpinan, semua cabang, hanya melihat)'] : $roles;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Pengguna $user = null): array
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50', Rule::unique('t_user', 'username')->ignore($user?->id)],
            'real_name' => ['required', 'string', 'max:100'],
            'hak' => ['required', Rule::in(array_keys($this->roles()))],
            'status' => ['required', Rule::in(['0', '1'])],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ]);

        $data['password'] = filled($data['password'] ?? null) ? Hash::make($data['password']) : $user->password;

        return $data + ['tgl_update' => now(), 'user_update' => $request->user()->username];
    }
}
