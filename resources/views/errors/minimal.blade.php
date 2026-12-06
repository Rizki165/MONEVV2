@php
    // Tampilan semua halaman kesalahan. Pesan dari aplikasi dipakai kalau ada, selain itu dijelaskan apa yang harus dilakukan.
    $code = trim($__env->yieldContent('code'));
    [$title, $help] = match ($code) {
        '403' => ['Tidak bisa dilakukan', 'Akun Anda tidak punya izin untuk halaman ini.'],
        '404' => ['Data tidak ditemukan', 'Mungkin sudah dihapus atau alamatnya salah.'],
        '419' => ['Halaman terlalu lama terbuka', 'Kembali, muat ulang halamannya, lalu simpan sekali lagi.'],
        '429' => ['Terlalu banyak percobaan', 'Tunggu satu menit, lalu coba lagi.'],
        '503' => ['Aplikasi sedang diperbaiki', 'Coba lagi beberapa menit lagi.'],
        default => ['Terjadi kesalahan', 'Kembali dan coba lagi. Kalau masih terjadi, hubungi pengelola aplikasi.'],
    };
    $message = $code === '403' && isset($exception) && ! in_array($exception->getMessage(), ['', 'This action is unauthorized.'], true) ? $exception->getMessage() : $help;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} | KSP Sejahtera Abadi</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-mark.png') }}">
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="grid min-h-screen place-items-center bg-slate-50 p-4 font-sans text-slate-700 antialiased">
    <main class="card w-full max-w-md p-8 text-center">
        <img src="{{ asset('images/logo-mark.png') }}" alt="" class="mx-auto h-12">
        <h1 class="mt-5 text-xl font-bold text-slate-900">{{ $title }}</h1>
        <p class="mt-2 text-sm text-slate-500">{{ $message }}</p>
        <div class="mt-6 flex justify-center gap-2">
            <button type="button" onclick="history.back()" class="btn btn-secondary">Kembali</button>
            <a href="{{ url('/') }}" class="btn btn-primary">Ke Beranda</a>
        </div>
        <p class="mt-6 text-xs text-slate-400">Kode {{ $code }}</p>
    </main>
</body>
</html>
