<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0070b8">

    <title>@yield('title', 'Dashboard') | KSP Sejahtera Abadi</title>

    <link rel="icon" type="image/png" href="{{ asset('images/logo-mark.png') }}">

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @stack('styles')

    {{-- Dijalankan sebelum halaman digambar supaya sidebar yang disembunyikan tidak sempat berkedip --}}
    <script>
        try {
            document.documentElement.classList.toggle('sidebar-hidden', localStorage.getItem('sidebar-hidden') === '1');
        } catch {}
    </script>
</head>

<body class="min-h-screen bg-slate-50 font-sans text-slate-700 antialiased" x-data="pageLayout()">

    <div class="flex min-h-screen">

        @include('components.sidebar')

        <div class="flex min-w-0 flex-1 flex-col">

            @include('components.header')

            <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8 lg:py-8 print:p-0">
                <div class="mx-auto max-w-screen-2xl">
                    <x-flash />

                    @yield('content')
                </div>
            </main>

        </div>

    </div>

    @stack('scripts')

</body>
</html>
