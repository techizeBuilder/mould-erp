{{-- Single-series bar chart: $title, $points [label, value], $money (bool). Hover a bar for its value. --}}
@php
    $max = max(1, collect($points)->max('value'));
    $fmtValue = fn ($v) => ($money ?? false) ? '₹'.\App\Support\Money::format($v, 0) : number_format($v);
    $total = collect($points)->sum('value');
    $step = max(1, (int) ceil(count($points) / 12)); // label every n-th bar so they never collide
@endphp
<div class="card card-indigo">
    <div class="card-header">
        <h2 class="card-title">{{ $title }}</h2>
        <span class="text-sm font-semibold text-slate-600 tabular-nums">Total {{ $fmtValue($total) }}</span>
    </div>
    <div class="p-5">
        <div class="relative flex h-44 items-end gap-[2px] border-b border-slate-200">
            @foreach ($points as $p)
                <div class="group relative flex h-full flex-1 items-end justify-center">
                    <div class="w-full max-w-8 rounded-t-[4px] bg-brand-500 transition group-hover:bg-brand-700"
                         style="height: {{ $p['value'] > 0 ? max(2, round($p['value'] / $max * 100, 1)) : 0 }}%"></div>
                    <div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 rounded-md bg-navy-900 px-2 py-1 text-xs whitespace-nowrap text-white shadow-lg group-hover:block">
                        {{ $p['label'] }}: <span class="font-bold tabular-nums">{{ $fmtValue($p['value']) }}</span>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="mt-1.5 flex gap-[2px] text-[10.5px] text-slate-500">
            @foreach ($points as $p)
                <div class="flex-1 truncate text-center">{{ $loop->index % $step === 0 ? $p['label'] : '' }}</div>
            @endforeach
        </div>
    </div>
</div>
