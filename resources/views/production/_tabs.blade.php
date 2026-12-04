{{-- Production section tabs: each in its own colour, the open one filled. --}}
@php
    $prodTabs = [
        'production.index' => ['Shift sheet', 'calendar', 'from-indigo-500 to-blue-600', 'bg-indigo-50 text-indigo-700 ring-indigo-200 hover:bg-indigo-100'],
        'production.queue' => ['Orders to make', 'document', 'from-amber-500 to-orange-600', 'bg-amber-50 text-amber-800 ring-amber-200 hover:bg-amber-100'],
        'production.machines' => ['Machines', 'cog', 'from-emerald-500 to-teal-600', 'bg-emerald-50 text-emerald-800 ring-emerald-200 hover:bg-emerald-100'],
    ];
@endphp
<div class="flex flex-wrap items-center justify-between gap-3">
    <nav class="flex flex-wrap gap-2 text-sm" aria-label="Production">
        @foreach ($prodTabs as $route => [$label, $icon, $on, $off])
            <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif
               class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 font-bold ring-1 transition {{ request()->routeIs($route) ? 'bg-gradient-to-r '.$on.' text-white shadow-lg ring-transparent' : $off }}">
                <x-icon :name="$icon" class="h-5 w-5" /> {{ $label }}
            </a>
        @endforeach
    </nav>
    <div class="flex flex-wrap gap-2">
        @module('quality', 'show')
            <a href="{{ route('quality.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-fuchsia-500 to-purple-600 px-4 py-2.5 text-sm font-bold text-white shadow-lg transition hover:-translate-y-0.5">
                <x-icon name="shield" class="h-5 w-5" /> Quality Check
            </a>
        @endmodule
        @module('packaging', 'show')
            <a href="{{ route('packaging.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-teal-500 to-emerald-600 px-4 py-2.5 text-sm font-bold text-white shadow-lg transition hover:-translate-y-0.5">
                <x-icon name="box" class="h-5 w-5" /> Packaging
            </a>
        @endmodule
    </div>
</div>
