@extends('layouts.app')

@section('title', 'Dashboard')
@section('breadcrumb', 'Welcome back, '.auth()->user()->name)

@php
    // Links keep the chosen period and tab; $extra overrides either.
    $dashUrl = fn (array $extra = []) => route('dashboard', array_filter(array_merge(
        ['period' => $period, 'tab' => $tab] + ($period === 'custom' ? ['from' => $from->toDateString(), 'to' => $to->toDateString()] : []),
        $extra
    )));
    $rangeText = $from->isSameDay($to)
        ? $from->format('l, d M Y')
        : $from->format('d M Y').' – '.$to->format('d M Y');
    $tabTones = [
        'finance' => 'from-emerald-500 to-teal-600',
        'modules' => 'from-brand-600 to-indigo-600',
        'sales' => 'from-amber-500 to-orange-600',
        'factory' => 'from-violet-600 to-fuchsia-600',
        'users' => 'from-sky-500 to-cyan-600',
    ];
@endphp

@section('content')
    {{-- Period filter --}}
    <div class="card card-plain p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav class="flex flex-wrap gap-1.5 rounded-xl bg-slate-100 p-1 text-sm" aria-label="Period">
                @foreach ($periods as $key => $label)
                    @if ($key === 'custom')
                        <button type="button" data-custom-toggle
                                class="rounded-lg px-3.5 py-1.5 font-semibold transition {{ $period === 'custom' ? 'bg-white text-brand-700 shadow-sm ring-1 ring-slate-200' : 'text-slate-600 hover:bg-white/70 hover:text-slate-900' }}">
                            <x-icon name="calendar" class="-mt-0.5 mr-1 inline h-4 w-4" />{{ $label }}
                        </button>
                    @else
                        <a href="{{ $dashUrl(['period' => $key, 'from' => null, 'to' => null]) }}" @if ($period === $key) aria-current="true" @endif
                           class="rounded-lg px-3.5 py-1.5 font-semibold transition {{ $period === $key ? 'bg-white text-brand-700 shadow-sm ring-1 ring-slate-200' : 'text-slate-600 hover:bg-white/70 hover:text-slate-900' }}">{{ $label }}</a>
                    @endif
                @endforeach
            </nav>
            <div class="flex items-center gap-2 text-sm text-slate-500">
                <x-icon name="clock" class="h-4 w-4" /> Showing <span class="font-semibold text-slate-800">{{ $rangeText }}</span>
            </div>
        </div>

        <form method="GET" action="{{ route('dashboard') }}" id="custom-range"
              class="{{ $period === 'custom' ? '' : 'hidden' }} mt-4 flex flex-wrap items-end gap-3 border-t border-slate-100 pt-4">
            <input type="hidden" name="period" value="custom">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div>
                <label for="from" class="form-label">From</label>
                <input type="date" id="from" name="from" class="form-input" value="{{ $from->toDateString() }}" max="{{ now()->toDateString() }}" required>
            </div>
            <div>
                <label for="to" class="form-label">To</label>
                <input type="date" id="to" name="to" class="form-input" value="{{ $to->toDateString() }}" max="{{ now()->toDateString() }}" required>
            </div>
            <button type="submit" class="btn btn-primary"><x-icon name="check" class="h-4 w-4" /> Apply</button>
        </form>
    </div>

    {{-- Tabs: only the ones this login has access to --}}
    <nav class="mt-5 flex flex-wrap gap-2 text-sm" aria-label="Dashboard sections">
        @foreach ($tabs as $key => [$label, $icon])
            <a href="{{ $dashUrl(['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
               class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 font-bold ring-1 transition {{ $tab === $key ? 'bg-gradient-to-r '.$tabTones[$key].' text-white shadow-lg ring-transparent' : 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50 hover:text-slate-900' }}">
                <x-icon :name="$icon" class="h-5 w-5" /> {{ $label }}
            </a>
        @endforeach
    </nav>

    <div class="mt-5">
        @include('dashboard._'.$tab, $data)
    </div>
@endsection

@push('scripts')
<script>
    document.querySelector('[data-custom-toggle]')?.addEventListener('click', () => {
        const form = document.getElementById('custom-range');
        form.classList.toggle('hidden');
        if (!form.classList.contains('hidden')) form.querySelector('input[type=date]').focus();
    });
</script>
@endpush
