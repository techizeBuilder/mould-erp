{{-- Factory: production, quality, packing in the period; stock and purchase as they stand now. Each block needs its own module right. --}}
@php
    $n = fn ($v, $d = 0) => number_format((float) $v, $d);
@endphp

<div class="space-y-6">
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @isset($production)
            @include('dashboard._stat', ['label' => 'Pieces produced', 'value' => $n($production['pieces']), 'icon' => 'cog', 'tone' => 'from-violet-600 to-fuchsia-600',
                'hint' => $n($production['hours'], 1).' machine hrs · '.$n($production['raw_kg'], 1).' kg raw · '.$n($production['kwh'], 1).' kWh', 'href' => route('production.index')])
        @endisset
        @isset($quality)
            @php $checked = $quality['approved'] + $quality['semi'] + $quality['rejected']; @endphp
            @include('dashboard._stat', ['label' => 'QC approved', 'value' => $n($quality['approved']), 'icon' => 'check', 'tone' => 'from-emerald-500 to-teal-600',
                'hint' => ($checked ? round($quality['approved'] / $checked * 100, 1).'% pass · ' : '').$n($quality['rejected']).' rejected · '.$n($quality['semi']).' semi', 'href' => route('quality.index')])
            @include('dashboard._stat', ['label' => 'Waiting for QC', 'value' => $n($quality['pending']), 'icon' => 'shield', 'tone' => 'from-amber-500 to-orange-600',
                'hint' => 'Production entries not yet checked', 'href' => route('quality.index')])
        @endisset
        @isset($packaging)
            @include('dashboard._stat', ['label' => 'Pieces packed', 'value' => $n($packaging['pieces']), 'icon' => 'cube', 'tone' => 'from-teal-500 to-emerald-600',
                'hint' => $n($packaging['packs']).' cartons / bags', 'href' => route('packaging.index')])
        @endisset
        @isset($inventory)
            @include('dashboard._stat', ['label' => 'Low-stock items', 'value' => $n($inventory['low_count']), 'icon' => 'alert', 'tone' => 'from-rose-500 to-pink-600',
                'hint' => 'At or below reorder level now', 'href' => route('inventory.items.index')])
        @endisset
        @isset($purchase)
            @include('dashboard._stat', ['label' => 'Purchase requests', 'value' => $n($purchase['raised']), 'icon' => 'truck', 'tone' => 'from-sky-500 to-cyan-600',
                'hint' => $purchase['open'].' open · '.$purchase['ordered'].' ordered (now)', 'href' => route('purchase.requests.index')])
        @endisset
        @isset($gate)
            @include('dashboard._stat', ['label' => 'Vehicles left (gate pass)', 'value' => $n($gate['exited']), 'icon' => 'truck', 'tone' => 'from-slate-600 to-slate-800',
                'hint' => $gate['waiting'].' waiting at the gate now', 'href' => $gate['href']])
        @endisset
        @isset($production)
            @include('dashboard._stat', ['label' => 'Jobs to make', 'value' => $n(($production['jobs']['queued'] ?? 0) + ($production['jobs']['in_production'] ?? 0)), 'icon' => 'document', 'tone' => 'from-brand-600 to-indigo-600',
                'hint' => ($production['jobs']['in_production'] ?? 0).' running · '.($production['jobs']['queued'] ?? 0).' queued', 'href' => route('production.queue')])
        @endisset
    </div>

    @isset($production)
        @if (count($production['trend']))
            @include('dashboard._trend', ['title' => 'Pieces produced', 'points' => $production['trend'], 'money' => false])
        @endif
    @endisset

    <div class="grid gap-6 xl:grid-cols-2">
        @isset($production)
            <div class="card card-violet">
                <div class="card-header"><h2 class="card-title">Output by machine</h2></div>
                <div class="overflow-x-auto">
                    <table class="table-classic">
                        <thead><tr><th>Machine</th><th class="text-right">Hours</th><th class="text-right">Pieces</th><th class="text-right">Per hour</th></tr></thead>
                        <tbody>
                        @forelse ($production['by_machine'] as $row)
                            <tr>
                                <td class="font-semibold text-slate-800">{{ $row->machine?->name ?? '—' }}</td>
                                <td class="text-right tabular-nums">{{ $n($row->hours, 1) }}</td>
                                <td class="text-right font-semibold tabular-nums">{{ $n($row->pieces) }}</td>
                                <td class="text-right tabular-nums">{{ $row->hours > 0 ? $n($row->pieces / $row->hours) : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-8 text-center text-slate-500">No production entered in this period.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endisset

        @isset($inventory)
            <div class="card card-rose">
                <div class="card-header">
                    <h2 class="card-title">Running low</h2>
                    <a href="{{ route('inventory.items.index') }}" class="text-sm font-semibold text-brand-600 hover:underline">Inventory</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="table-classic">
                        <thead><tr><th>Item</th><th class="text-right">In stock</th><th class="text-right">Reorder at</th></tr></thead>
                        <tbody>
                        @forelse ($inventory['low'] as $item)
                            <tr>
                                <td><div class="font-semibold text-slate-800">{{ $item->name }}</div><div class="text-xs text-slate-500">{{ $item->code }}</div></td>
                                <td class="text-right font-semibold text-rose-600 tabular-nums">{{ $n($item->quantity, 2) }} {{ $item->unit }}</td>
                                <td class="text-right tabular-nums">{{ $n($item->reorder_level, 2) }} {{ $item->unit }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="py-8 text-center text-slate-500">All stock is above its reorder level.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endisset
    </div>
</div>
