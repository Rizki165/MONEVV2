<?php

namespace App\Models;

use Database\Factories\PenggunaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Hash;

/**
 * Pengguna aplikasi dari tabel lama t_user.
 */
class Pengguna extends Authenticatable
{
    /** @use HasFactory<PenggunaFactory> */
    use HasFactory;

    public const ROLES = ['superadmin', 'admin', 'User'];

    /**
     * Pimpinan (C-level): melihat semua cabang dan mengatur akun, tetapi tidak memasukkan data.
     */
    public const EXECUTIVE = 'direksi';

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 't_user';

    protected $fillable = ['id', 'username', 'password', 'real_name', 'hak', 'status', 'user_lastlogin', 'tgl_update', 'user_update'];

    protected $hidden = ['password'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['id' => 'integer', 'user_lastlogin' => 'date'];
    }

    public function getRememberTokenName(): string
    {
        return '';
    }

    public function isAdmin(): bool
    {
        return in_array(strtolower((string) $this->hak), ['admin', 'superadmin'], true);
    }

    public function isExecutive(): bool
    {
        return strtolower((string) $this->hak) === self::EXECUTIVE;
    }

    /**
     * Kata sandi lama tersimpan sebagai MD5 atau SHA-1 dan tidak diubah, supaya aplikasi lama tetap bisa dipakai.
     */
    public function hasPassword(string $password): bool
    {
        $stored = (string) $this->password;

        return match (true) {
            str_starts_with($stored, '$2y$') => Hash::check($password, $stored),
            strlen($stored) === 40 => hash_equals(strtolower($stored), sha1($password)),
            strlen($stored) === 32 => hash_equals(strtolower($stored), md5($password)),
            default => false,
        };
    }
}
