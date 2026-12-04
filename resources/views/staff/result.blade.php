@extends('staff.layout')

@section('title', $scan['ok'] ? 'हाजिरी दर्ज' : 'हाजिरी नहीं लगी')

@section('content')
    @if ($scan['ok'])
        <div class="rounded-2xl border-2 border-emerald-400 bg-emerald-50 p-6 text-center">
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-500 text-4xl text-white">✓</div>
            <h1 class="mt-4 text-2xl font-extrabold text-emerald-800">{{ $scan['title'] }}</h1>
            <div class="mt-1 text-lg font-bold text-navy-900">{{ $employee->name }}</div>
            <p class="mt-3 text-base text-slate-700">{{ $scan['message'] }}</p>
        </div>
    @else
        <div class="rounded-2xl border-2 border-red-400 bg-red-50 p-6 text-center">
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-red-500 text-4xl text-white">✕</div>
            <h1 class="mt-4 text-2xl font-extrabold text-red-700">हाजिरी नहीं लगी</h1>
            <div class="mt-2 text-lg font-bold text-navy-900">{{ $scan['title'] }}</div>
            <p class="mt-2 text-base text-slate-700">{{ $scan['message'] }}</p>
        </div>
    @endif
    <p class="text-center text-xs text-slate-500">स्कैन का समय: {{ $scan['at'] }}</p>
    <a href="{{ route('staff.home') }}" class="btn btn-secondary w-full justify-center">मेरी हाजिरी देखें</a>
@endsection
