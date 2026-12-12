<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo-mark.png') }}">
    @vite(['resources/css/app.css'])
</head>
{{-- Halaman cetak terpisah: langsung membuka dialog cetak, bisa juga disimpan sebagai PDF --}}
<body class="bg-slate-100 print:bg-white" onload="window.print()">
    <div class="mx-auto flex w-fit flex-col gap-6 py-8 print:block print:p-0">
        @include('perjanjian.dokumen')
    </div>
</body>
</html>
