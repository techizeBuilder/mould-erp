{{-- Centred card for the signed-out password screens. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ \App\Support\Settings::faviconUrl() }}">
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-page px-4 py-12 font-sans text-slate-800 antialiased">
<div class="w-full max-w-md rounded-2xl border border-slate-200 border-t-4 border-t-brand-600 bg-white p-8 shadow-xl shadow-slate-900/5">
    <img src="{{ \App\Support\Settings::logoUrl() }}" alt="{{ config('app.name') }} logo" class="mb-6 h-16 w-auto">
    <h1 class="text-[1.4rem] font-extrabold text-navy-900">@yield('title')</h1>

    @if (session('status'))
        <div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mt-4 rounded-lg border border-red-200 border-l-4 border-l-red-600 bg-red-50 px-4 py-2.5 text-sm text-red-800">{{ $errors->first() }}</div>
    @endif

    @yield('content')

    <a href="{{ route('login') }}" class="mt-5 inline-block text-sm font-semibold text-brand-600 hover:underline">← Back to sign in</a>
</div>
</body>
</html>
