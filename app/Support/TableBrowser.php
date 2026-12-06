<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;

/**
 * Cari, urutkan, dan bagi halaman untuk semua daftar data (dipakai bersama komponen x-data-table).
 */
class TableBrowser
{
    private const EXPORT_LIMIT = 100000;

    /**
     * @param  list<string>  $searchable
     * @param  list<string>  $sortable
     */
    public static function paginate(Builder $query, array $searchable, array $sortable, string $defaultSort, string $defaultDirection = 'asc'): LengthAwarePaginator
    {
        $request = request();
        $search = $request->string('cari')->trim()->value();

        if ($search !== '') {
            $query->where(function (Builder $query) use ($searchable, $search) {
                foreach ($searchable as $column) {
                    $query->orWhere($column, 'like', '%'.addcslashes($search, '%_\\').'%');
                }
            });
        }

        $sort = in_array($request->query('urut'), $sortable, true) ? $request->query('urut') : null;
        $direction = $sort ? ($request->query('arah') === 'desc' ? 'desc' : 'asc') : $defaultDirection;
        $perPage = in_array($request->integer('tampil'), [10, 25, 50, 100], true) ? $request->integer('tampil') : 10;

        // Ekspor Excel meminta seluruh data dalam satu halaman
        if ($request->boolean('ekspor')) {
            $perPage = self::EXPORT_LIMIT;
        }

        return $query->orderBy($sort ?? $defaultSort, $direction)->paginate($perPage)->withQueryString();
    }
}
