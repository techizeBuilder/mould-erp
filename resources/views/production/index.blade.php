@extends('layouts.app')

@section('title', 'Production')
@section('breadcrumb', 'Production / Shift sheet')

@use('App\Models\StockItem')
@use('App\Models\Product')

@php
    $fmt = fn ($n) => number_format((float) $n);
    $num = fn ($n) => $n === null || (float) $n == 0 ? '' : rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
    $hrs = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.') ?: '0';
    $kwh = fn ($n) => $n === null ? '—' : rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $canSave = auth()->user()->canModule('production', 'create');
    $canEdit = auth()->user()->canModule('production', 'edit');

    // What each product option weighs, so raw material can be worked out as pieces are typed.
    $weights = $jobs->toBase()->mapWithKeys(fn ($j) => ['job:'.$j->id => (float) $j->product->weight_grams])
        ->merge($products->toBase()->mapWithKeys(fn ($p) => ['product:'.$p->id => (float) $p->weight_grams]));
    $units = $materials->toBase()->mapWithKeys(fn ($i) => [$i->id => $i->unit]);
    $matById = $materials->keyBy('id');
    $sourceOf = fn ($e) => $e->production_job_id ? 'job:'.$e->production_job_id : ($e->product_id ? 'product:'.$e->product_id : '');
    // The product picker: [label, sub, picture] of a chosen value. An order no longer running still shows from its saved line.
    $optByValue = $productOptions->keyBy('v');
    $pick = function ($value) use ($optByValue, $shiftEntries) {
        if ((string) $value === '') return ['', '', null];
        if ($o = $optByValue->get($value)) return [$o['label'], $o['sub'], $o['img']];
        [$k, $id] = array_pad(explode(':', (string) $value, 2), 2, null);
        $e = $k === 'job' ? $shiftEntries->firstWhere('production_job_id', (int) $id) : $shiftEntries->firstWhere('product_id', (int) $id);
        return $e?->product ? [$e->product->name, $e->job?->salesOrder?->code ?? 'For stock', $e->product->imageUrl()] : [$value, '', null];
    };
    $mouldOptions = $moulds->map(fn ($md) => ['id' => $md->id, 'code' => $md->code, 'name' => $md->name, 'cav' => $md->cavities, 'img' => $md->imageUrl(), 'status' => $md->status])->values();
    $sheetShifts = $shifts->isEmpty() ? collect([null]) : $shifts;
    $dayQs = ['date' => $date->toDateString()];
    $shiftName = ($shift?->name ?? 'Day').' shift';

    // Colourful shift tabs, from each shift's colour.
    $grad = ['sky' => 'from-sky-500 to-cyan-600', 'amber' => 'from-amber-500 to-orange-600', 'violet' => 'from-violet-500 to-purple-600',
             'emerald' => 'from-emerald-500 to-teal-600', 'rose' => 'from-rose-500 to-pink-600', 'slate' => 'from-slate-600 to-slate-800'];
    $tint = ['sky' => 'bg-sky-50 text-sky-800 ring-sky-200 hover:bg-sky-100', 'amber' => 'bg-amber-50 text-amber-800 ring-amber-200 hover:bg-amber-100',
             'violet' => 'bg-violet-50 text-violet-800 ring-violet-200 hover:bg-violet-100', 'emerald' => 'bg-emerald-50 text-emerald-800 ring-emerald-200 hover:bg-emerald-100',
             'rose' => 'bg-rose-50 text-rose-800 ring-rose-200 hover:bg-rose-100', 'slate' => 'bg-slate-100 text-slate-800 ring-slate-200 hover:bg-slate-200'];
    $colourOf = fn ($s) => $s && isset($grad[$s->colour]) ? $s->colour : 'sky';

    $counts = $machines->countBy('status');
    $downTotal = fn ($machineId) => collect($downBy)->reduce(fn ($c, $d) => [
        'paused' => $c['paused'] + ($d[$machineId]['paused'] ?? 0), 'maintenance' => $c['maintenance'] + ($d[$machineId]['maintenance'] ?? 0),
    ], ['paused' => 0, 'maintenance' => 0]);
@endphp

@section('content')
    <div class="space-y-5">
        @include('production._tabs')

        {{-- Date and the day at a glance --}}
        <div class="grid gap-3 lg:grid-cols-[auto_1fr]">
            <form method="GET" class="flex flex-wrap items-center gap-2 rounded-xl border border-indigo-200 bg-gradient-to-r from-indigo-50 to-sky-50 px-4 py-3">
                <input type="hidden" name="shift" value="{{ $shift?->id }}">
                <x-icon name="calendar" class="h-5 w-5 text-indigo-600" />
                <a href="{{ route('production.index', ['date' => $date->copy()->subDay()->toDateString(), 'shift' => $shift?->id]) }}" class="btn btn-secondary btn-sm" aria-label="Previous day"><x-icon name="chevron-left" class="h-4 w-4" /></a>
                <input type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input w-auto font-semibold" onchange="this.form.submit()" aria-label="Date">
                @if ($date->lt(today()))
                    <a href="{{ route('production.index', ['date' => $date->copy()->addDay()->toDateString(), 'shift' => $shift?->id]) }}" class="btn btn-secondary btn-sm" aria-label="Next day"><x-icon name="chevron-right" class="h-4 w-4" /></a>
                    <a href="{{ route('production.index', ['shift' => $shift?->id]) }}" class="btn btn-sm bg-indigo-600 text-white hover:bg-indigo-700">Today</a>
                @else
                    <span class="rounded-full bg-emerald-500 px-2.5 py-0.5 text-xs font-bold text-white">TODAY</span>
                @endif
                <span class="text-sm font-bold text-indigo-900">{{ $date->format('l, d M Y') }}</span>
            </form>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
                <div class="rounded-xl bg-gradient-to-br from-indigo-500 to-blue-600 px-4 py-3 text-white shadow">
                    <div class="text-xs font-semibold text-white/80">Produced today</div>
                    <div class="font-display text-xl font-extrabold">{{ $fmt($entries->sum('quantity')) }} <span class="text-xs">pcs</span></div>
                </div>
                <div class="rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 px-4 py-3 text-white shadow">
                    <div class="text-xs font-semibold text-white/80">Running</div>
                    <div class="font-display text-xl font-extrabold" data-count="active">{{ $counts['active'] ?? 0 }} <span class="text-xs">machines</span></div>
                </div>
                <div class="rounded-xl bg-gradient-to-br from-amber-400 to-orange-500 px-4 py-3 text-white shadow">
                    <div class="text-xs font-semibold text-white/85">Paused</div>
                    <div class="font-display text-xl font-extrabold" data-count="paused">{{ $counts['paused'] ?? 0 }} <span class="text-xs">machines</span></div>
                </div>
                <div class="rounded-xl bg-gradient-to-br from-rose-500 to-red-600 px-4 py-3 text-white shadow">
                    <div class="text-xs font-semibold text-white/80">Maintenance</div>
                    <div class="font-display text-xl font-extrabold" data-count="maintenance">{{ $counts['maintenance'] ?? 0 }} <span class="text-xs">machines</span></div>
                </div>
                @module('quality', 'show')
                    <a href="{{ route('quality.index') }}" class="col-span-2 rounded-xl bg-gradient-to-br from-fuchsia-500 to-purple-600 px-4 py-3 text-white shadow transition hover:-translate-y-0.5 sm:col-span-1">
                @else
                    <div class="col-span-2 rounded-xl bg-gradient-to-br from-fuchsia-500 to-purple-600 px-4 py-3 text-white shadow sm:col-span-1">
                @endmodule
                    <div class="text-xs font-semibold text-white/80">Waiting for QC</div>
                    <div class="font-display text-xl font-extrabold">{{ $fmt($pendingQc) }} <span class="text-xs">pcs</span></div>
                @module('quality', 'show')</a>@else</div>@endmodule
            </div>
        </div>

        {{-- Running orders --}}
        <form method="POST" action="{{ route('production.running') }}" class="card overflow-hidden">
            @csrf
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-brand-100 bg-gradient-to-r from-brand-50 to-white px-5 py-3">
                <div>
                    <h2 class="card-title flex items-center gap-2"><x-icon name="document" class="h-5 w-5 text-brand-600" /> Running orders</h2>
                    <p class="text-xs text-slate-500">Tick the orders being made now (several allowed). Their products are offered on every machine.</p>
                </div>
                @if ($canEdit && $orders->isNotEmpty())<button class="btn btn-primary btn-sm"><x-icon name="check" class="h-4 w-4" /> Update running orders</button>@endif
            </div>
            @if ($orders->isEmpty())
                <p class="px-5 py-4 text-sm text-slate-500">No approved orders waiting to be made. You can still record production for stock.</p>
            @else
                <div class="grid gap-2 p-4 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach ($orders as $orderJobs)
                        @php $o = $orderJobs->first()->salesOrder; $isRunning = $orderJobs->contains('running', true); @endphp
                        <label class="flex cursor-pointer gap-3 rounded-lg border-2 p-3 transition {{ $isRunning ? 'border-brand-400 bg-brand-50' : 'border-slate-200 hover:border-brand-200 hover:bg-slate-50' }}">
                            <input type="checkbox" name="order_ids[]" value="{{ $o->id }}" class="mt-1 h-4 w-4 accent-brand-600" @checked($isRunning) @disabled(! $canEdit)>
                            <span class="min-w-0 flex-1">
                                <span class="font-mono text-xs font-bold text-navy-800">{{ $o->code }}</span>
                                @if ($isRunning)<span class="badge bg-brand-600 text-white">Running</span>@endif
                                <span class="block truncate text-xs text-slate-500">{{ $o->customer?->company_name }}@if ($o->required_by) · <span class="{{ $o->required_by->lt(today()) ? 'font-semibold text-red-600' : '' }}">by {{ $o->required_by->format('d M') }}</span>@endif</span>
                                @foreach ($orderJobs as $j)
                                    <span class="block truncate text-xs text-slate-700">{{ $j->product->name }} · <strong>{{ $fmt($j->remaining()) }}</strong> left</span>
                                @endforeach
                            </span>
                        </label>
                    @endforeach
                </div>
            @endif
        </form>

        {{-- Shift tabs --}}
        <div>
            <nav class="flex flex-wrap gap-2" aria-label="Shifts">
                @foreach ($sheetShifts as $s)
                    @php
                        $sq = $entries->filter(fn ($e) => (int) $e->shift_id === (int) ($s?->id ?? 0))->sum('quantity');
                        $on = (int) ($s?->id ?? 0) === (int) $sk;
                        $c = $colourOf($s);
                    @endphp
                    <a href="{{ route('production.index', $dayQs + ['shift' => $s?->id]) }}" @if ($on) aria-current="page" @endif
                       class="flex items-center gap-3 rounded-xl px-4 py-2.5 ring-1 transition {{ $on ? 'bg-gradient-to-r '.$grad[$c].' text-white shadow-lg ring-transparent' : $tint[$c] }}">
                        <x-icon name="clock" class="h-5 w-5 {{ $on ? 'text-white' : '' }}" />
                        <span>
                            <span class="block text-sm font-bold">{{ $s?->name ?? 'Day' }} shift</span>
                            <span class="block text-xs {{ $on ? 'text-white/85' : 'opacity-75' }}">{{ $s ? $s->timing() : 'Whole day' }}</span>
                        </span>
                        <span class="rounded-lg px-2 py-0.5 text-sm font-extrabold tabular-nums {{ $on ? 'bg-white/25' : 'bg-white/80' }}">{{ $fmt($sq) }}</span>
                    </a>
                @endforeach
            </nav>

            @php $c = $colourOf($shift); @endphp
            <form method="POST" action="{{ route('production.sheet.save') }}" class="card mt-3 overflow-hidden" id="sheet" autocomplete="off">
                @csrf
                <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                <input type="hidden" name="shift" value="{{ $shift?->id }}">
                <div class="flex flex-wrap items-center justify-between gap-3 bg-gradient-to-r {{ $grad[$c] }} px-5 py-3 text-white">
                    <div>
                        <h2 class="font-display text-lg font-extrabold">{{ $shiftName }} · {{ $date->format('d M Y') }}</h2>
                        <p class="text-xs text-white/85">
                            @if ($shift){{ $shift->timing() }} · {{ $shift->hoursLabel() }} working ·@endif
                            @if ($liveShift)<span class="rounded bg-white/25 px-1.5 font-semibold">● Running now</span> ·@endif
                            Enter today's production and save. Each new day starts at 0.
                            @unless ($shift) Add shifts in HR → Shifts for a sheet per shift.@endunless
                        </p>
                    </div>
                    @if ($canSave && $machines->isNotEmpty())<button class="btn bg-white font-bold text-slate-800 shadow hover:bg-white/90"><x-icon name="check" class="h-4 w-4" /> Save {{ $shiftName }}</button>@endif
                </div>

                @if ($errors->any())
                    <div class="border-b border-red-200 bg-red-50 px-5 py-3 text-sm text-red-800">
                        Nothing was saved. Fix these and save again:
                        <ul class="mt-1 list-disc pl-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
                    </div>
                @endif

                @if ($machines->isEmpty())
                    <p class="px-5 py-10 text-center text-sm text-slate-500">No machines on this shift yet. Add them below: once added they stay on this sheet every day.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="table-classic min-w-[80rem]" data-window-from="{{ $windowFrom->getTimestampMs() }}" data-window-to="{{ $windowTo->getTimestampMs() }}">
                            <thead>
                            <tr>
                                <th class="w-60">Machine</th>
                                <th class="min-w-[36rem]">Products made · pieces · running hours · raw materials</th>
                                <th class="min-w-[15rem]">Moulds used</th>
                                <th class="w-36">Stopped</th>
                                <th class="w-28 text-right">Electricity (kWh)</th>
                                <th class="w-8"></th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($machines as $m)
                                @php
                                    $es = $cell->get($m->id, collect());
                                    $lockedEs = $es->filter(fn ($e) => $e->qualityCheck);
                                    $openEs = $es->reject(fn ($e) => $e->qualityCheck)->values();
                                    $n = "rows[{$sk}][{$m->id}]";
                                    $o = "rows.{$sk}.{$m->id}";
                                    $ideal = (float) $m->ideal_rate;
                                    $idealShift = $ideal && $shiftHours ? $ideal * $shiftHours : null;
                                    $d = $down[$m->id] ?? ['paused' => 0, 'maintenance' => 0, 'open' => null, 'open_hours' => 0];
                                    $openKind = $d['open']?->kind;
                                    $basePaused = $d['paused'] - ($openKind === 'paused' ? $d['open_hours'] : 0);
                                    $baseMaint = $d['maintenance'] - ($openKind === 'maintenance' ? $d['open_hours'] : 0);
                                    $defRun = $shiftHours !== null ? max(0, $shiftHours - $d['paused'] - $d['maintenance']) : null;

                                    // Product lines: what was typed (after a failed save), else what is saved, else one line to start with.
                                    if (is_array($oldLines = old("$o.lines"))) {
                                        $plines = collect($oldLines)->map(fn ($l) => [
                                            'id' => $l['id'] ?? '', 'source' => $l['source'] ?? '', 'quantity' => $l['quantity'] ?? '', 'hours' => $l['hours'] ?? '',
                                            'materials' => (array) ($l['materials'] ?? []), 'touched' => true, 'auto' => false,
                                        ])->all();
                                    } elseif ($openEs->isNotEmpty()) {
                                        $plines = $openEs->map(fn ($e) => [
                                            'id' => $e->id, 'source' => $sourceOf($e), 'quantity' => $e->quantity ?: ($e->product_id ? 0 : ''), 'hours' => $hrs($e->hours),
                                            'materials' => $e->materials->map(fn ($l) => ['item' => $l->stock_item_id, 'qty' => $num($l->quantity)])->all(),
                                            'touched' => true, 'auto' => false,
                                        ])->all();
                                    } elseif ($lockedEs->isEmpty()) {
                                        $plines = [['id' => '', 'source' => $lastSource[$m->id] ?? '', 'quantity' => '', 'hours' => $defRun !== null ? $hrs($defRun) : '', 'materials' => [], 'touched' => false, 'auto' => true]];
                                    } else {
                                        $plines = [];
                                    }

                                    // Moulds: what was typed, else saved for this shift, else (a fresh shift) what the machine used last.
                                    $mouldIds = old("$o.moulds") ?? ($shiftMoulds[$m->id] ?? ($es->isEmpty() ? ($lastMoulds[$m->id] ?? []) : []));
                                    $kwhValue = old("$o.electricity_kwh", $openEs->whereNotNull('electricity_kwh')->isNotEmpty() ? (float) $openEs->sum('electricity_kwh') : '');
                                @endphp
                                <tr data-row data-machine="{{ $m->id }}" data-name="{{ $n }}" data-status="{{ $m->status }}" data-shift-hours="{{ $shiftHours }}" data-ideal="{{ $ideal }}"
                                    data-paused-base="{{ $basePaused }}" data-maint-base="{{ $baseMaint }}" data-open-kind="{{ $openKind }}" data-open-start="{{ $d['open']?->started_at->getTimestampMs() }}"
                                    @if ($lockedEs->isNotEmpty()) data-has-locked @endif
                                    class="align-top {{ $m->status === 'paused' ? 'bg-amber-50/70' : ($m->status === 'maintenance' ? 'bg-rose-50/70' : '') }}">
                                    <td>
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="min-w-0">
                                                <div class="font-mono text-xs font-bold text-navy-800">{{ $m->code }}</div>
                                                <div class="max-w-[12rem] truncate text-xs text-slate-500" title="{{ $m->name }}">{{ $m->name }}</div>
                                            </div>
                                            <span class="badge shrink-0 {{ $m->floorStatusTone() }}" data-status-badge>{{ $m->floorStatusLabel() }}</span>
                                        </div>
                                        <span class="badge mt-1 bg-indigo-50 text-indigo-700">{{ $m->categoryLabel() ?? 'Type not set' }}</span>
                                        <div class="mt-1 text-xs text-slate-500">
                                            @if ($idealShift)Ideal <strong class="text-slate-700">{{ $fmt($idealShift) }}</strong> / shift · {{ $fmt($ideal) }}/h
                                            @elseif ($ideal)Ideal {{ $fmt($ideal) }}/h @else<span class="text-slate-400">Ideal rate not set (Machines tab)</span>@endif
                                        </div>
                                        @if ($canSave && $liveShift)
                                            <div class="mt-2 flex gap-1.5">
                                                <button type="button" data-state-btn="paused" data-url="{{ route('production.machines.state', $m) }}"
                                                        class="flex-1 rounded-lg px-2 py-1.5 text-xs font-bold ring-1 transition"></button>
                                                <button type="button" data-state-btn="maintenance" data-url="{{ route('production.machines.state', $m) }}"
                                                        class="flex-1 rounded-lg px-2 py-1.5 text-xs font-bold ring-1 transition"></button>
                                            </div>
                                            <div class="mt-1 text-[11px] font-semibold" data-since></div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="space-y-2">
                                            @foreach ($lockedEs as $e)
                                                <div class="rounded-lg border border-emerald-200 bg-emerald-50/60 p-2 text-sm">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        @if ($img = $e->product?->imageUrl())<img src="{{ $img }}" alt="" class="h-9 w-9 cursor-zoom-in rounded-md bg-white object-contain ring-1 ring-slate-200" data-zoom="{{ $img }}" data-zoom-caption="{{ $e->product?->name }}">@endif
                                                        <span class="min-w-0 flex-1"><span class="block font-semibold text-slate-800">{{ $e->product?->name ?? '—' }}</span>
                                                            <span class="block text-xs text-slate-500">{{ $e->job?->salesOrder?->code ?? 'For stock' }} · {{ $hrs($e->hours) }} h running</span></span>
                                                        <span class="text-right"><span class="block text-lg font-bold tabular-nums">{{ $fmt($e->quantity) }}</span>
                                                            <span class="badge bg-emerald-100 text-emerald-700">{{ $fmt($e->qualityCheck->approved_qty) }} ok</span>
                                                            @if ($e->qualityCheck->semi_rejected_qty)<span class="badge bg-amber-50 text-amber-700">{{ $fmt($e->qualityCheck->semi_rejected_qty) }} reusable</span>@endif
                                                            @if ($e->qualityCheck->rejected_qty)<span class="badge bg-red-50 text-red-700">{{ $fmt($e->qualityCheck->rejected_qty) }} rej.</span>@endif</span>
                                                    </div>
                                                    <div class="mt-1 text-xs text-slate-600">@foreach ($e->materials as $l){{ $l->item?->name }}: <strong>{{ StockItem::qty($l->quantity) }}</strong> {{ $l->item?->unit }}@unless ($loop->last) · @endunless @endforeach
                                                        <span class="text-slate-400">· QC done · locked</span></div>
                                                </div>
                                            @endforeach
                                            <div class="space-y-2" data-plines>
                                                @foreach ($plines as $i => $line)
                                                    @include('production._line', ['n' => $n, 'i' => $i, 'line' => $line, 'code' => $m->code, 'errKey' => "$o.lines.$i"])
                                                @endforeach
                                            </div>
                                            @if ($canSave)
                                                <button type="button" class="inline-flex items-center gap-1 rounded-lg border border-dashed border-brand-300 px-2.5 py-1 text-xs font-bold text-brand-700 hover:bg-brand-50" data-add-pline>
                                                    <x-icon name="plus" class="h-3.5 w-3.5" /> Add product
                                                </button>
                                            @endif
                                            @error("$o.hours")<p class="form-error">{{ $message }}</p>@enderror
                                        </div>
                                    </td>
                                    <td>
                                        <div data-moulds data-selected="{{ json_encode(array_values(array_map('intval', (array) $mouldIds))) }}" data-fitted="{{ json_encode($fitted[$m->id] ?? []) }}">
                                            <div class="flex flex-wrap gap-1.5" data-mould-chips></div>
                                            @if ($canSave)
                                                <select class="form-input mt-1.5 py-1 text-sm" data-mould-add aria-label="Add a mould used on {{ $m->code }}">
                                                    <option value="">+ Add mould…</option>
                                                </select>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="flex flex-col gap-1 text-[11px] font-semibold">
                                            <span class="rounded bg-amber-100 px-1.5 py-0.5 text-amber-800">⏸ Paused <span data-paused-show>{{ $hrs($d['paused']) }}</span> h</span>
                                            <span class="rounded bg-rose-100 px-1.5 py-0.5 text-rose-800">🔧 Maint. <span data-maint-show>{{ $hrs($d['maintenance']) }}</span> h</span>
                                        </div>
                                    </td>
                                    <td><input name="{{ $n }}[electricity_kwh]" type="number" min="0" step="0.01" value="{{ $kwhValue }}" placeholder="0" class="form-input text-right" aria-label="Electricity on {{ $m->code }}" @disabled(! $canSave)>
                                        @if ($lockedEs->whereNotNull('electricity_kwh')->isNotEmpty())<div class="mt-1 text-right text-[11px] text-slate-500">+ {{ $kwh($lockedEs->sum('electricity_kwh')) }} on QC-done lines</div>@endif
                                        @error("$o.electricity_kwh")<p class="form-error">{{ $message }}</p>@enderror</td>
                                    <td>
                                        @if ($canEdit)
                                            <button type="submit" form="rm-{{ $m->id }}" class="text-slate-300 hover:text-red-600" title="Remove {{ $m->code }} from this shift"><x-icon name="trash" class="h-4 w-4" /></button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                            @if ($shiftEntries->isNotEmpty())
                                <tfoot>
                                <tr class="bg-slate-50 font-semibold">
                                    <td>Saved for this shift</td>
                                    <td class="text-sm">{{ $fmt($shiftEntries->sum('quantity')) }} pcs · {{ $hrs($shiftEntries->sum('hours')) }} h running · {{ StockItem::qty($shiftEntries->sum('raw_kg')) }} kg raw material</td>
                                    <td class="text-xs">{{ $shiftMoulds->flatten()->unique()->count() }} moulds</td>
                                    <td></td>
                                    <td class="text-right tabular-nums">{{ $kwh($shiftEntries->sum('electricity_kwh')) }}</td>
                                    <td></td>
                                </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                    @if ($canSave)
                        <div class="sticky bottom-0 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-white/95 px-5 py-3 backdrop-blur">
                            <span class="text-xs text-slate-500">A machine can make several products in a shift: use <strong>+ Add product</strong> for each, with its own pieces, hours and raw material. Add the moulds used on each machine. Pause / Maintenance: click when the machine stops, click again when it runs. Stock is taken out of Inventory when you save.</span>
                            <button class="btn btn-primary"><x-icon name="check" class="h-4 w-4" /> Save {{ $shiftName }}</button>
                        </div>
                    @endif
                @endif
            </form>

            {{-- A blank product line, copied by "+ Add product" (__ROW__ / __LINE__ are filled in). --}}
            <template id="tpl-line">
                @include('production._line', ['n' => '__ROW__', 'i' => '__LINE__', 'line' => ['auto' => false], 'code' => 'this machine', 'errKey' => '__none__'])
            </template>
            <template id="tpl-noimg"><x-icon name="cube" class="h-4 w-4 text-slate-400" /></template>

            {{-- The product picker's drop-down (one for the page, opened under the line's button) and the picture viewer. --}}
            <div class="fixed z-50 hidden w-[26rem] max-w-[95vw] overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl shadow-slate-900/20" id="ppick-panel" role="dialog" aria-label="Pick a product">
                <div class="relative border-b border-slate-100 p-2">
                    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-4 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input type="search" class="form-input py-1.5 pl-8 text-sm" placeholder="Search product, code or order…" autocomplete="off" data-ppick-search>
                </div>
                <div class="max-h-[22rem] overflow-y-auto py-1" data-ppick-list></div>
                <div class="border-t border-slate-100 px-3 py-1.5 text-[11px] text-slate-400">Click a picture to see it big.</div>
            </div>
            <div class="fixed inset-0 z-[60] hidden items-center justify-center bg-slate-900/80 p-6 backdrop-blur-sm" id="zoom-box" role="dialog" aria-modal="true" aria-label="Product picture">
                <figure class="relative max-h-full max-w-4xl">
                    <button type="button" class="absolute -top-3 -right-3 rounded-full bg-white p-1.5 text-slate-700 shadow-lg hover:bg-slate-100" data-zoom-close aria-label="Close"><x-icon name="x" class="h-5 w-5" /></button>
                    <img src="" alt="" class="max-h-[80vh] max-w-full rounded-xl bg-white object-contain p-2 shadow-2xl" data-zoom-img>
                    <figcaption class="mt-2 text-center text-sm font-semibold text-white" data-zoom-caption></figcaption>
                </figure>
            </div>
            <template id="tpl-material">
                <option value="">— Raw material —</option>
                @foreach ($materials->groupBy('kind') as $kind => $items)
                    <optgroup label="{{ StockItem::KINDS[$kind] ?? $kind }}">
                        @foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }} ({{ StockItem::qty($i->quantity) }} {{ $i->unit }} in stock)</option>@endforeach
                    </optgroup>
                @endforeach
            </template>

            {{-- Remove-from-shift buttons live in the sheet; their forms sit here (forms can't be nested). --}}
            @if ($canEdit)
                @foreach ($machines as $m)
                    <form method="POST" action="{{ route('production.shift-machines.remove', $m) }}" id="rm-{{ $m->id }}" class="hidden" data-confirm="Remove {{ $m->code }} from the {{ $shiftName }}? Its past production stays recorded.">
                        @csrf @method('DELETE')
                        <input type="hidden" name="shift" value="{{ $shift?->id }}">
                    </form>
                @endforeach

                <form method="POST" action="{{ route('production.shift-machines.add') }}" class="mt-3 flex flex-wrap items-center gap-2 rounded-xl border-2 border-dashed border-emerald-300 bg-emerald-50/60 px-4 py-3">
                    @csrf
                    <input type="hidden" name="shift" value="{{ $shift?->id }}">
                    <span class="flex items-center gap-1.5 text-sm font-bold text-emerald-800"><x-icon name="plus" class="h-4 w-4" /> Add machine to {{ $shiftName }}</span>
                    @if ($addable->isEmpty())
                        <span class="text-sm text-slate-500">All machines are on this shift. Add new machines in <a href="{{ route('masters.machines.index') }}" class="font-semibold text-brand-600 hover:underline">Machine Master</a>.</span>
                    @else
                        <select name="machine_id" class="form-input w-auto min-w-[16rem] text-sm" aria-label="Machine to add" required>
                            <option value="">— Select machine —</option>
                            @foreach ($addable as $m)
                                <option value="{{ $m->id }}">{{ $m->code }} · {{ \Illuminate\Support\Str::limit($m->name, 45) }}{{ $m->categoryLabel() ? ' · '.$m->categoryLabel() : '' }}</option>
                            @endforeach
                        </select>
                        <input name="ideal_rate" type="number" min="0" step="0.01" class="form-input w-32 text-right text-sm" placeholder="Ideal pcs/h" aria-label="Ideal rate">
                        @if ($shifts->count() > 1)
                            <label class="flex items-center gap-1.5 text-sm text-slate-600"><input type="checkbox" name="all_shifts" value="1"> Add to all shifts</label>
                        @endif
                        <button class="btn btn-sm bg-emerald-600 text-white hover:bg-emerald-700">Add</button>
                        @error('machine_id')<p class="form-error w-full">{{ $message }}</p>@enderror
                    @endif
                </form>
            @endif
        </div>

        {{-- Product-wise production for the date --}}
        <div class="card overflow-hidden">
            <div class="border-b border-violet-100 bg-gradient-to-r from-violet-50 to-white px-5 py-3"><h2 class="card-title flex items-center gap-2"><x-icon name="cube" class="h-5 w-5 text-violet-600" /> Product-wise production · {{ $date->format('d M Y') }}</h2></div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead>
                    <tr>
                        <th>Product</th><th>Type</th>
                        @foreach ($sheetShifts as $s)<th class="text-right">{{ $s?->name ?? 'Day' }}</th>@endforeach
                        <th class="text-right">Total pcs</th><th>Raw materials used</th><th class="text-right">QC approved</th><th class="text-right">Rejected</th><th class="text-right">Waiting QC</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($productWise as $rows)
                        @php
                            $p = $rows->first()->product;
                            $ok = $rows->sum(fn ($e) => $e->qualityCheck?->approved_qty ?? 0);
                            $rej = $rows->sum(fn ($e) => $e->qualityCheck?->rejected_qty ?? 0);
                            $wait = $rows->where('qc_status', 'pending')->sum('quantity');
                            $used = $rows->flatMap->materials->groupBy('stock_item_id');
                        @endphp
                        <tr>
                            <td><div class="text-sm font-semibold text-slate-800">{{ $p?->name }}</div>
                                <div class="text-xs text-slate-500">{{ $rows->map(fn ($e) => $e->job?->salesOrder?->code)->filter()->unique()->join(', ') ?: 'For stock' }}</div></td>
                            <td><span class="badge bg-violet-100 text-violet-800">{{ Product::TYPES[$p?->product_type] ?? ucfirst((string) $p?->product_type) }}</span></td>
                            @foreach ($sheetShifts as $s)
                                @php $q = $rows->filter(fn ($e) => (int) $e->shift_id === (int) ($s?->id ?? 0))->sum('quantity'); @endphp
                                <td class="text-right tabular-nums {{ $q ? '' : 'text-slate-300' }}">{{ $q ? $fmt($q) : '—' }}</td>
                            @endforeach
                            <td class="text-right text-base font-bold tabular-nums">{{ $fmt($rows->sum('quantity')) }}</td>
                            <td class="text-xs">@forelse ($used as $ls)<div>{{ $ls->first()->item?->name }}: <strong>{{ StockItem::qty($ls->sum('quantity')) }}</strong> {{ $ls->first()->item?->unit }}</div>@empty <span class="text-slate-400">—</span> @endforelse</td>
                            <td class="text-right font-semibold tabular-nums text-emerald-700">{{ $fmt($ok) }}</td>
                            <td class="text-right tabular-nums {{ $rej ? 'font-semibold text-red-700' : 'text-slate-400' }}">{{ $fmt($rej) }}</td>
                            <td class="text-right tabular-nums {{ $wait ? 'font-semibold text-amber-700' : 'text-slate-400' }}">{{ $fmt($wait) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ 7 + $sheetShifts->count() }}" class="py-6 text-center text-sm text-slate-500">Nothing saved for this date yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Machine-wise production for the date --}}
        <div class="card overflow-hidden">
            <div class="border-b border-teal-100 bg-gradient-to-r from-teal-50 to-white px-5 py-3"><h2 class="card-title flex items-center gap-2"><x-icon name="cog" class="h-5 w-5 text-teal-600" /> Machine-wise production · {{ $date->format('d M Y') }}</h2></div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead>
                    <tr>
                        <th>Machine</th>
                        @foreach ($sheetShifts as $s)<th class="text-right">{{ $s?->name ?? 'Day' }}</th>@endforeach
                        <th class="text-right">Total pcs</th><th class="text-right">Running hrs</th><th class="text-right">Paused hrs</th><th class="text-right">Maint. hrs</th>
                        <th class="text-right">Rate / hour</th><th class="text-right">Raw material</th><th class="text-right">Electricity</th><th>Moulds used</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($machineWise as $rows)
                        @php
                            $m = $rows->first()->machine; $qty = $rows->sum('quantity'); $run = (float) $rows->sum('hours');
                            $rate = $run > 0 ? $qty / $run : null; $dt = $downTotal($m->id);
                            $pct = $rate && $m->ideal_rate ? round($rate * 100 / (float) $m->ideal_rate) : null;
                        @endphp
                        <tr>
                            <td><span class="font-mono text-xs font-bold text-navy-800">{{ $m->code }}</span>
                                <div class="text-xs text-slate-500">{{ $m->categoryLabel() ?? '' }} · {{ \Illuminate\Support\Str::limit($m->name, 40) }}</div></td>
                            @foreach ($sheetShifts as $s)
                                @php $q = $rows->filter(fn ($e) => (int) $e->shift_id === (int) ($s?->id ?? 0))->sum('quantity'); @endphp
                                <td class="text-right tabular-nums {{ $q ? '' : 'text-slate-300' }}">{{ $q ? $fmt($q) : '—' }}</td>
                            @endforeach
                            <td class="text-right text-base font-bold tabular-nums">{{ $fmt($qty) }}</td>
                            <td class="text-right tabular-nums text-emerald-700">{{ $hrs($run) }}</td>
                            <td class="text-right tabular-nums {{ $dt['paused'] > 0.005 ? 'font-semibold text-amber-700' : 'text-slate-400' }}">{{ $hrs($dt['paused']) }}</td>
                            <td class="text-right tabular-nums {{ $dt['maintenance'] > 0.005 ? 'font-semibold text-rose-700' : 'text-slate-400' }}">{{ $hrs($dt['maintenance']) }}</td>
                            <td class="text-right tabular-nums">{{ $rate ? $fmt($rate) : '—' }}@if ($pct !== null)<div class="text-xs font-semibold {{ $pct >= 90 ? 'text-emerald-700' : ($pct >= 70 ? 'text-amber-700' : 'text-red-700') }}">{{ $pct }}% of ideal</div>@endif</td>
                            <td class="text-right tabular-nums">{{ StockItem::qty($rows->sum('raw_kg')) }} kg</td>
                            <td class="text-right tabular-nums">{{ $kwh($rows->sum('electricity_kwh')) }} kWh</td>
                            <td class="text-xs">{{ ($mouldsByMachine[$m->id] ?? collect())->map(fn ($r) => $r->mould?->code)->filter()->unique()->join(', ') ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ 9 + $sheetShifts->count() }}" class="py-6 text-center text-sm text-slate-500">Nothing saved for this date yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Last 7 days, shift-wise --}}
        <div class="card overflow-hidden">
            <div class="border-b border-sky-100 bg-gradient-to-r from-sky-50 to-white px-5 py-3"><h2 class="card-title flex items-center gap-2"><x-icon name="chart" class="h-5 w-5 text-sky-600" /> Last 7 days, shift-wise (pieces)</h2></div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead>
                    <tr>
                        <th>Date</th>
                        @foreach ($shifts as $s)<th class="text-right">{{ $s->name }}</th>@endforeach
                        <th class="text-right">Total</th><th class="text-right">Raw material</th><th class="text-right">Electricity</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($weekDates as $wd)
                        @php $day = $week->get($wd->toDateString(), collect()); @endphp
                        <tr class="{{ $wd->isSameDay($date) ? 'bg-indigo-50' : '' }}">
                            <td class="whitespace-nowrap"><a href="{{ route('production.index', ['date' => $wd->toDateString(), 'shift' => $shift?->id]) }}" class="font-semibold text-brand-600 hover:underline">{{ $wd->format('D, d M') }}</a></td>
                            @foreach ($shifts as $s)
                                @php $q = $day->firstWhere('shift_id', $s->id)?->qty; @endphp
                                <td class="text-right tabular-nums {{ $q ? '' : 'text-slate-300' }}">{{ $q ? $fmt($q) : '—' }}</td>
                            @endforeach
                            <td class="text-right font-bold tabular-nums">{{ $day->sum('qty') ? $fmt($day->sum('qty')) : '—' }}</td>
                            <td class="text-right tabular-nums">{{ $day->sum('raw') ? StockItem::qty($day->sum('raw')).' kg' : '—' }}</td>
                            <td class="text-right tabular-nums">{{ $day->sum('kwh') ? $kwh($day->sum('kwh')).' kWh' : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    (() => {
        const sheet = document.getElementById('sheet');
        if (!sheet) return;
        const weights = @json($weights), rawOf = @json($rawOf), units = @json($units);
        const options = @json($productOptions), moulds = @json($mouldOptions);
        const canSave = @json((bool) $canSave);
        const optBy = Object.fromEntries(options.map((o) => [o.v, o]));
        const mouldBy = Object.fromEntries(moulds.map((m) => [String(m.id), m]));
        const ctx = { date: @json($date->toDateString()), shift: @json($shift?->id) };
        const token = document.querySelector('meta[name="csrf-token"]').content;
        const table = sheet.querySelector('table[data-window-from]');
        const winFrom = table ? +table.dataset.windowFrom : 0, winTo = table ? +table.dataset.windowTo : 0;
        const tpl = (id) => document.getElementById(id).innerHTML;
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const round2 = (n) => Math.round(n * 100) / 100;
        const clock = (ms) => new Date(ms).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        const noImg = tpl('tpl-noimg');
        let restoring = false, lineNo = 1000;

        // Fill each raw-material dropdown from the shared option list, keeping the saved value the server selected.
        const fill = (select) => {
            const saved = [...select.options].find((o) => o.defaultSelected);
            const value = saved ? saved.value : select.value;
            select.innerHTML = tpl(select.dataset.fill);
            select.value = value;
            if (select.value !== value && value) { // e.g. an item no longer active: keep it
                select.add(new Option(select.dataset.keepLabel || value, value, true, true), 1);
            }
        };
        const fillAll = (root) => root.querySelectorAll('select[data-fill]').forEach((s) => {
            s.dataset.keepLabel = ([...s.options].find((o) => o.defaultSelected) || s.options[s.selectedIndex])?.text || '';
            fill(s);
        });
        fillAll(sheet);

        // ---- Picture viewer: any [data-zoom] picture opens big (and does not open what it sits in).
        const zoomBox = document.getElementById('zoom-box');
        const zoom = (src, caption) => {
            zoomBox.querySelector('[data-zoom-img]').src = src;
            zoomBox.querySelector('[data-zoom-caption]').textContent = caption || '';
            zoomBox.classList.replace('hidden', 'flex');
        };
        const unzoom = () => zoomBox.classList.replace('flex', 'hidden');
        document.addEventListener('click', (e) => {
            const z = e.target.closest('[data-zoom]');
            if (!z) return;
            e.preventDefault(); e.stopPropagation();
            zoom(z.dataset.zoom, z.dataset.zoomCaption);
        }, true);
        zoomBox.addEventListener('click', (e) => { if (e.target === zoomBox || e.target.closest('[data-zoom-close]')) unzoom(); });

        // ---- Product picker: one drop-down for the page, with pictures, opened under the line's button.
        const panel = document.getElementById('ppick-panel');
        const search = panel.querySelector('[data-ppick-search]'), list = panel.querySelector('[data-ppick-list]');
        let current = null;
        const thumb = (img, caption) => img
            ? `<img src="${esc(img)}" alt="" loading="lazy" class="h-full w-full cursor-zoom-in object-contain" data-zoom="${esc(img)}" data-zoom-caption="${esc(caption)}">`
            : noImg;
        const renderList = () => {
            const q = search.value.trim().toLowerCase(), value = current?.querySelector('[data-source]').value;
            const hits = options.filter((o) => !q || `${o.label} ${o.sub || ''}`.toLowerCase().includes(q)).slice(0, 300);
            let html = q ? '' : '<button type="button" data-v="" class="block w-full px-3 py-1.5 text-left text-sm text-slate-500 hover:bg-slate-50">— No product —</button>', group = null;
            hits.forEach((o) => {
                if (o.group !== group) {
                    group = o.group;
                    html += `<div class="px-3 pt-2 pb-1 text-[11px] font-bold tracking-wide text-slate-400 uppercase">${esc(group)}</div>`;
                }
                html += `<button type="button" data-v="${esc(o.v)}" class="flex w-full items-center gap-3 px-3 py-1.5 text-left hover:bg-brand-50 ${o.v === value ? 'bg-brand-50 ring-1 ring-brand-200 ring-inset' : ''}">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-md bg-slate-100 ring-1 ring-slate-200">${thumb(o.img, o.label)}</span>
                    <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold text-slate-800">${esc(o.label)}</span>
                    <span class="block truncate text-xs text-slate-500">${esc(o.sub || '')}</span></span></button>`;
            });
            list.innerHTML = hits.length || !q ? html : '<p class="px-3 py-3 text-sm text-slate-500">No products match.</p>';
        };
        const place = () => {
            if (!current) return;
            const r = current.querySelector('[data-ppick-open]').getBoundingClientRect();
            panel.style.left = Math.max(8, Math.min(r.left, innerWidth - panel.offsetWidth - 8)) + 'px';
            const below = innerHeight - r.bottom;
            if (below < 320 && r.top > below) { panel.style.top = ''; panel.style.bottom = (innerHeight - r.top + 4) + 'px'; }
            else { panel.style.bottom = ''; panel.style.top = (r.bottom + 4) + 'px'; }
        };
        const openPicker = (box) => {
            current = box; search.value = '';
            panel.classList.remove('hidden');
            renderList(); place(); search.focus();
        };
        const closePicker = () => { panel.classList.add('hidden'); current = null; };
        const setProduct = (box, v) => {
            const input = box.querySelector('[data-source]'), o = optBy[v];
            input.value = v;
            if (o || !v) {
                const label = box.querySelector('[data-ppick-label]');
                label.textContent = o ? o.label : '— Select product —';
                label.classList.toggle('text-slate-400', !o); label.classList.toggle('text-slate-800', !!o);
                box.querySelector('[data-ppick-sub]').textContent = o?.sub || '';
                box.querySelector('[data-ppick-thumb]').innerHTML = o?.img ? thumb(o.img, o.label) : noImg;
            }
            input.dispatchEvent(new Event('change', { bubbles: true }));
        };
        sheet.addEventListener('click', (e) => {
            const b = e.target.closest('[data-ppick-open]');
            if (!b || b.disabled) return;
            const box = b.closest('[data-ppick]');
            current === box ? closePicker() : openPicker(box);
        });
        list.addEventListener('click', (e) => {
            const b = e.target.closest('[data-v]');
            if (!b || !current) return;
            const box = current;
            closePicker();
            setProduct(box, b.dataset.v);
        });
        search.addEventListener('input', renderList);
        search.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') { e.preventDefault(); list.querySelector('[data-v]:not([data-v=""])')?.click(); }
        });
        document.addEventListener('click', (e) => {
            if (current && !panel.contains(e.target) && !e.target.closest('[data-ppick-open]')) closePicker();
        });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { unzoom(); closePicker(); } });
        window.addEventListener('resize', closePicker);
        window.addEventListener('scroll', (e) => { if (!panel.contains(e.target)) place(); }, true);

        // ---- Moulds used on each machine: chips, and a drop-down to add more (moulds fitted on the machine first).
        const setupMoulds = (row) => {
            const box = row.querySelector('[data-moulds]');
            if (!box) return;
            const chips = box.querySelector('[data-mould-chips]'), add = box.querySelector('[data-mould-add]');
            const fitted = JSON.parse(box.dataset.fitted || '[]').map(String);
            let selected = [...new Set(JSON.parse(box.dataset.selected || '[]').map(String))];
            const render = () => {
                chips.innerHTML = `<input type="hidden" name="${esc(row.dataset.name)}[moulds_sent]" value="1">` + (selected.length ? selected.map((id) => {
                    const md = mouldBy[id] || { id, code: 'Mould #' + id, name: '' };
                    return `<span class="inline-flex max-w-full items-center gap-1.5 rounded-lg bg-teal-50 py-1 pr-1.5 pl-1 text-xs ring-1 ring-teal-200" title="${esc(md.name)}">
                        <input type="hidden" name="${esc(row.dataset.name)}[moulds][]" value="${esc(id)}">
                        ${md.img ? `<img src="${esc(md.img)}" alt="" class="h-7 w-7 cursor-zoom-in rounded bg-white object-contain" data-zoom="${esc(md.img)}" data-zoom-caption="${esc(md.code + ' · ' + md.name)}">` : ''}
                        <span class="min-w-0"><span class="block font-mono font-bold text-teal-800">${esc(md.code)}</span>
                        <span class="block max-w-[10rem] truncate text-[11px] text-slate-500">${esc(md.name)}${md.cav ? ' · ' + esc(md.cav) + ' cav' : ''}</span></span>
                        ${canSave ? `<button type="button" class="ml-0.5 px-0.5 text-base leading-none text-teal-400 hover:text-red-600" data-mould-remove="${esc(id)}" title="Remove this mould" aria-label="Remove ${esc(md.code)}">×</button>` : ''}
                    </span>`;
                }).join('') : '<span class="text-xs text-slate-400">No mould added</span>');
                if (add) {
                    const opt = (md) => `<option value="${md.id}">${esc(md.code)} · ${esc(md.name)}${md.cav ? ' · ' + md.cav + ' cav' : ''}${md.status === 'maintenance' ? ' (under maintenance)' : ''}</option>`;
                    const free = moulds.filter((md) => !selected.includes(String(md.id)));
                    const fit = free.filter((md) => fitted.includes(String(md.id))), other = free.filter((md) => !fitted.includes(String(md.id)));
                    add.innerHTML = '<option value="">+ Add mould…</option>'
                        + (fit.length ? `<optgroup label="Fitted on this machine">${fit.map(opt).join('')}</optgroup>` : '')
                        + (other.length ? `<optgroup label="${fit.length ? 'Other moulds' : 'Moulds'}">${other.map(opt).join('')}</optgroup>` : '');
                }
            };
            row.addMould = (id) => {
                id = String(id ?? '');
                if (!id || selected.includes(id) || !mouldBy[id]) return;
                selected.push(id); render();
            };
            row.setMoulds = (ids) => { selected = [...new Set(ids.map(String))]; render(); };
            add?.addEventListener('change', () => { row.addMould(add.value); add.value = ''; keepDraft(); });
            chips.addEventListener('click', (e) => {
                const b = e.target.closest('[data-mould-remove]');
                if (!b) return;
                selected = selected.filter((x) => x !== b.dataset.mouldRemove);
                render(); keepDraft();
            });
            render();
        };

        // ---- One product line: pieces, running hours, raw materials (the first follows the product until changed).
        const setupLine = (row, pl) => {
            const box = pl.querySelector('[data-ppick]'), source = pl.querySelector('[data-source]');
            const qty = pl.querySelector('[data-qty]'), hours = pl.querySelector('[data-hours]'), rate = pl.querySelector('[data-rate]'), mats = pl.querySelector('[data-mats]');

            pl.update = () => {
                // A machine making one product: its running hours follow the shift less the stoppages, until typed.
                const only = row.querySelectorAll('[data-pline]').length === 1 && !row.hasAttribute('data-has-locked');
                const shiftHours = parseFloat(row.dataset.shiftHours || '');
                if (only && !hours.dataset.touched && !isNaN(shiftHours)) {
                    const d = row.downtime();
                    hours.value = round2(Math.max(0, shiftHours - d.paused - d.maintenance));
                }

                const pcs = parseInt(qty.value || '0', 10);
                if (mats.hasAttribute('data-auto')) {
                    const first = mats.querySelector('[data-line]'), item = first?.querySelector('[data-item]'), q = first?.querySelector('[data-mqty]');
                    if (item && q) {
                        if (rawOf[source.value]) item.value = String(rawOf[source.value]);
                        const w = weights[source.value] || 0;
                        q.value = pcs > 0 && w > 0 && units[item.value] === 'kg' ? Math.round(pcs * w) / 1000 : '';
                        first.querySelector('[data-unit]').textContent = units[item.value] || '';
                    }
                }

                const hrs = parseFloat(hours.value || '0'), ideal = parseFloat(row.dataset.ideal || '0');
                if (pcs > 0 && hrs > 0) {
                    const r = pcs / hrs, pct = ideal > 0 ? Math.round(r * 100 / ideal) : null;
                    rate.innerHTML = `<span class="text-slate-600">${Math.round(r).toLocaleString('en-IN')}/h</span>` + (pct !== null
                        ? ` <span class="rounded px-1.5 py-0.5 font-bold ${pct >= 90 ? 'bg-emerald-100 text-emerald-800' : (pct >= 70 ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800')}">${pct}%</span>` : '');
                } else {
                    rate.textContent = '—';
                }
            };

            const stopAuto = () => mats.removeAttribute('data-auto');
            pl.addMat = (key) => {
                stopAuto();
                const first = mats.querySelector('[data-line]'), line = first.cloneNode(true), i = key ?? lineNo++;
                const item = line.querySelector('[data-item]'), q = line.querySelector('[data-mqty]');
                item.name = `${mats.dataset.name}[${i}][item]`; q.name = `${mats.dataset.name}[${i}][qty]`;
                item.innerHTML = tpl('tpl-material'); item.value = ''; q.value = ''; line.querySelector('[data-unit]').textContent = '';
                mats.appendChild(line);
                return line;
            };

            hours.addEventListener('input', () => { hours.dataset.touched = '1'; });
            [qty, hours].forEach((el) => el.addEventListener('input', pl.update));
            source.addEventListener('change', () => {
                pl.update();
                if (!restoring) row.addMould?.(optBy[source.value]?.mould); // the product's mould goes on the machine's list
            });
            mats.addEventListener('input', stopAuto);
            mats.addEventListener('change', (ev) => {
                if (ev.target.matches('[data-item]')) ev.target.closest('[data-line]').querySelector('[data-unit]').textContent = units[ev.target.value] || '';
            });
            pl.addEventListener('click', (ev) => {
                const del = ev.target.closest('[data-del-line]');
                if (del) {
                    stopAuto();
                    const line = del.closest('[data-line]');
                    if (mats.querySelectorAll('[data-line]').length > 1) line.remove();
                    else { line.querySelector('[data-item]').value = ''; line.querySelector('[data-mqty]').value = ''; line.querySelector('[data-unit]').textContent = ''; }
                    keepDraft();
                } else if (ev.target.closest('[data-add-line]')) {
                    pl.addMat().querySelector('[data-item]').focus();
                } else if (ev.target.closest('[data-del-pline]')) {
                    const saved = pl.querySelector('input[name$="[id]"]').value;
                    if (saved && !confirm('Remove this product from the machine? Its pieces and raw material come off when you save.')) return;
                    pl.remove();
                    row.refresh(); keepDraft();
                }
            });
            pl.update();
        };

        // ---- Machine rows.
        const STYLE = {
            paused:      { idle: ['⏸ Pause', 'bg-white text-amber-700 ring-amber-300 hover:bg-amber-50'], on: ['▶ Resume', 'bg-amber-500 text-white ring-amber-500 shadow'] },
            maintenance: { idle: ['🔧 Maintenance', 'bg-white text-rose-700 ring-rose-300 hover:bg-rose-50'], on: ['✔ Done', 'bg-rose-600 text-white ring-rose-600 shadow'] },
        };
        const ROW_TONE = { paused: 'bg-amber-50/70', maintenance: 'bg-rose-50/70' };

        sheet.querySelectorAll('[data-row]').forEach((row) => {
            const pausedShow = row.querySelector('[data-paused-show]'), maintShow = row.querySelector('[data-maint-show]');
            const since = row.querySelector('[data-since]');

            // Hours stopped so far in this shift (a stoppage still going keeps counting).
            row.downtime = () => {
                const open = row.dataset.openKind, start = +row.dataset.openStart || 0;
                const openH = open && start ? Math.max(0, Math.min(Date.now(), winTo) - Math.max(start, winFrom)) / 3600000 : 0;
                return {
                    paused: (parseFloat(row.dataset.pausedBase) || 0) + (open === 'paused' ? openH : 0),
                    maintenance: (parseFloat(row.dataset.maintBase) || 0) + (open === 'maintenance' ? openH : 0),
                };
            };
            row.refresh = () => {
                const d = row.downtime();
                if (pausedShow) pausedShow.textContent = round2(d.paused);
                if (maintShow) maintShow.textContent = round2(d.maintenance);
                row.querySelectorAll('[data-pline]').forEach((pl) => pl.update?.());
            };
            row.addLine = (key) => {
                const k = key ?? lineNo++;
                const wrap = document.createElement('div');
                wrap.innerHTML = tpl('tpl-line').replaceAll('__ROW__', row.dataset.name).replaceAll('__LINE__', k).trim();
                const pl = wrap.firstElementChild;
                row.querySelector('[data-plines]').appendChild(pl);
                fillAll(pl);
                setupLine(row, pl);
                return pl;
            };

            const paintButtons = () => {
                row.querySelectorAll('[data-state-btn]').forEach((b) => {
                    const kind = b.dataset.stateBtn, on = row.dataset.status === kind, [label, cls] = STYLE[kind][on ? 'on' : 'idle'];
                    b.textContent = label;
                    b.className = 'flex-1 rounded-lg px-2 py-1.5 text-xs font-bold ring-1 transition ' + cls;
                    b.dataset.next = on ? 'active' : kind;
                });
                row.classList.remove('bg-amber-50/70', 'bg-rose-50/70');
                if (ROW_TONE[row.dataset.status]) row.classList.add(ROW_TONE[row.dataset.status]);
                if (since) {
                    const start = +row.dataset.openStart || 0;
                    since.textContent = row.dataset.openKind && start ? (row.dataset.openKind === 'paused' ? 'Paused' : 'Under maintenance') + ' since ' + clock(start) : '';
                    since.className = 'mt-1 text-[11px] font-semibold ' + (row.dataset.openKind === 'paused' ? 'text-amber-700' : 'text-rose-700');
                }
            };

            // Pause / maintenance buttons: each click is timed on the server.
            row.querySelectorAll('[data-state-btn]').forEach((b) => b.addEventListener('click', async () => {
                b.disabled = true;
                try {
                    const body = new FormData();
                    body.append('state', b.dataset.next); body.append('date', ctx.date); if (ctx.shift) body.append('shift', ctx.shift);
                    const res = await fetch(b.dataset.url, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } });
                    if (!res.ok) throw new Error();
                    const j = await res.json();
                    Object.assign(row.dataset, { status: j.status, pausedBase: j.paused, maintBase: j.maintenance, openKind: j.open_kind || '', openStart: j.open_start || '' });
                    const badge = row.querySelector('[data-status-badge]');
                    badge.textContent = j.label; badge.className = 'badge shrink-0 ' + j.tone;
                    recount();
                    paintButtons(); row.refresh();
                } catch (e) {
                    alert('Could not change the machine status. Please reload the page and try again.');
                } finally { b.disabled = false; }
            }));

            row.querySelector('[data-add-pline]')?.addEventListener('click', () => {
                const pl = row.addLine();
                row.refresh(); keepDraft();
                pl.querySelector('[data-ppick-open]').click();
            });

            setupMoulds(row);
            row.querySelectorAll('[data-pline]').forEach((pl) => setupLine(row, pl));
            paintButtons();
            row.refresh();
            setInterval(() => { if (row.dataset.openKind) row.refresh(); }, 30000);
        });

        // Running / paused / maintenance counts at the top follow the buttons.
        function recount() {
            const c = { active: 0, paused: 0, maintenance: 0 };
            sheet.querySelectorAll('[data-row]').forEach((r) => { c[r.dataset.status] = (c[r.dataset.status] || 0) + 1; });
            Object.entries(c).forEach(([k, v]) => {
                const el = document.querySelector(`[data-count="${k}"]`);
                if (el) el.firstChild.textContent = v + ' ';
            });
        }

        // ---- Unsaved changes survive a page refresh: kept in this tab until the sheet is saved.
        const draftKey = `production-sheet:v2:${ctx.date}:${ctx.shift || 0}`;
        const skip = new Set(['_token', 'date', 'shift']);
        function keepDraft() {
            if (restoring) return;
            const data = [];
            new FormData(sheet).forEach((v, k) => { if (!skip.has(k)) data.push([k, v]); });
            try { sessionStorage.setItem(draftKey, JSON.stringify(data)); } catch (e) { /* storage full or off */ }
        }
        const keysOf = (names, re) => [...new Set(names.map((n) => n.match(re)?.[1]).filter((k) => k !== undefined))];
        const reEsc = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

        const restore = () => {
            let draft;
            try { draft = JSON.parse(sessionStorage.getItem(draftKey) || 'null'); } catch (e) { return; }
            if (!Array.isArray(draft) || !canSave) return;
            restoring = true;
            try {
                sheet.querySelectorAll('[data-row]').forEach((row) => {
                    const pre = row.dataset.name, mine = draft.filter(([k]) => k.startsWith(pre + '['));
                    if (!mine.length) return;
                    const names = mine.map(([k]) => k);

                    // Product lines as they were: missing ones are added back, removed ones taken off again.
                    const lineKeys = keysOf(names, new RegExp('^' + reEsc(pre) + '\\[lines\\]\\[([^\\]]+)\\]'));
                    const have = Object.fromEntries([...row.querySelectorAll('[data-pline]')].map((pl) => [pl.dataset.key, pl]));
                    Object.entries(have).forEach(([k, pl]) => { if (!lineKeys.includes(k)) pl.remove(); });
                    lineKeys.forEach((k) => {
                        const pl = have[k] || row.addLine(k);
                        if (/^\d+$/.test(k)) lineNo = Math.max(lineNo, +k + 1);
                        const mats = pl.querySelector('[data-mats]'), mpre = `${pre}[lines][${k}][materials]`;
                        const matKeys = keysOf(names, new RegExp('^' + reEsc(mpre) + '\\[([^\\]]+)\\]'));
                        mats.querySelectorAll('[data-line]').forEach((line) => {
                            const j = line.querySelector('[data-item]').name.slice(mpre.length).match(/^\[([^\]]+)\]/)?.[1];
                            if (!matKeys.includes(j) && mats.querySelectorAll('[data-line]').length > 1) line.remove();
                        });
                        matKeys.forEach((j) => {
                            if (!sheet.querySelector(`[name="${CSS.escape(`${mpre}[${j}][item]`)}"]`)) pl.addMat(j);
                            if (/^\d+$/.test(j)) lineNo = Math.max(lineNo, +j + 1);
                        });
                    });

                    if (names.includes(pre + '[moulds_sent]')) row.setMoulds?.(mine.filter(([k]) => k === pre + '[moulds][]').map(([, v]) => v));

                    mine.forEach(([name, value]) => {
                        if (name.endsWith('[moulds][]') || name.endsWith('[moulds_sent]') || name.endsWith('[id]')) return;
                        const el = sheet.querySelector(`[name="${CSS.escape(name)}"]`);
                        if (!el || el.disabled || el.value === value) return;
                        if (el.matches('[data-source]')) { setProduct(el.closest('[data-ppick]'), value); return; }
                        if (el.type === 'hidden') return;
                        if (el.tagName === 'SELECT' && ![...el.options].some((o) => o.value === value)) return;
                        el.value = value;
                        if (el.matches('[data-hours]')) el.dataset.touched = '1';
                        if (el.matches('[data-item]')) el.closest('[data-line]').querySelector('[data-unit]').textContent = units[value] || '';
                    });
                    row.refresh();
                });
            } finally { restoring = false; }
        };
        restore();
        sheet.addEventListener('input', keepDraft);
        sheet.addEventListener('change', keepDraft);
        sheet.addEventListener('submit', () => { try { sessionStorage.removeItem(draftKey); } catch (e) { /* ignore */ } });
    })();
</script>
@endpush
