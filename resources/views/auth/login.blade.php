<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0070b8">
    <title>Login | KSP Sejahtera Abadi</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-mark.png') }}">
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="grid min-h-screen place-items-center bg-gradient-to-br from-brand-500 to-brand-800 p-4 font-sans text-slate-700 antialiased">
<main class="w-full max-w-md">
    <form method="POST" action="{{ $needsFirstUser ? route('login.first-user') : route('login.store') }}" class="card space-y-4 p-6 sm:p-8">
        @csrf

        <div class="text-center">
            <img src="{{ asset('images/logo-mark.png') }}" alt="" class="mx-auto h-12 w-auto">
            <p class="mt-3 text-xs font-semibold tracking-wide text-brand-700">KSP SEJAHTERA ABADI</p>
            <h1 class="mt-2 text-lg font-bold text-slate-900">{{ $needsFirstUser ? 'Buat Pengguna Pertama' : 'Masuk ke Aplikasi' }}</h1>
            <p class="mt-1 text-sm text-slate-500">
                {{ $needsFirstUser ? 'Database ini belum punya pengguna. Akun pertama menjadi superadmin.' : 'Cabang yang dibuka mengikuti akun Anda.' }}
            </p>
        </div>

        @if ($needsFirstUser)
        <x-field label="Nama Lengkap" name="real_name" required autofocus />
        @endif
        <x-field label="Username" name="username" required autocomplete="username" :autofocus="! $needsFirstUser" />
        <x-field label="Kata Sandi" name="password" type="password" required :autocomplete="$needsFirstUser ? 'new-password' : 'current-password'" />
        @if ($branchChoices)
        <x-field label="Cabang" name="cabang" :options="$branchChoices" required />
        @endif
        @if ($needsFirstUser)
        <x-field label="Ulangi Kata Sandi" name="password_confirmation" type="password" required autocomplete="new-password" />
        @endif

        <button type="submit" class="btn btn-primary w-full">
            <x-icon name="log-in" class="size-4" /> {{ $needsFirstUser ? 'Buat dan Masuk' : 'Login' }}
        </button>
    </form>
</main>
</body>
</html>
