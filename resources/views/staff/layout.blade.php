<!DOCTYPE html>
<html lang="hi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'हाजिरी') · {{ config('company.name') }}</title>
    <link rel="icon" href="{{ \App\Support\Settings::faviconUrl() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
    <style>body { font-family: 'Noto Sans Devanagari', system-ui, sans-serif; }</style>
</head>
<body class="min-h-screen bg-page text-slate-800 antialiased">
    <header class="bg-gradient-to-r from-navy-900 to-brand-800 px-4 py-3 text-white">
        <div class="mx-auto flex max-w-md items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <img src="{{ \App\Support\Settings::logoUrl() }}" alt="" class="h-8 w-8 rounded bg-white p-0.5">
                <div class="leading-tight">
                    <div class="text-sm font-bold">{{ config('company.name') }}</div>
                    <div class="text-[11px] text-white/70">कर्मचारी हाजिरी</div>
                </div>
            </div>
            @isset($employee)
                <form method="POST" action="{{ route('staff.logout') }}">
                    @csrf
                    <button class="rounded bg-white/10 px-3 py-1 text-xs font-semibold hover:bg-white/20">लॉग आउट</button>
                </form>
            @endisset
        </div>
    </header>
    <main class="mx-auto max-w-md space-y-5 px-4 py-6">
        @if (session('status'))
            <div class="rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @yield('content')
    </main>
</body>
</html>
