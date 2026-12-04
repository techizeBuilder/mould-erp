@extends('layouts.app')

@section('title', 'Production Machines')
@section('breadcrumb', 'Production / Machines')

@use('App\Models\Machine')

@section('content')
    <div class="space-y-6">
        @include('production._tabs')

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($machines as $m)
                @php
                    $s = $stats->get($m->id);
                    $rate = $s && (float) $s->hrs > 0 ? $s->qty / $s->hrs : null;
                @endphp
                <div class="card {{ $m->status === 'maintenance' ? 'border-red-200' : ($m->status === 'paused' ? 'border-amber-200' : '') }}">
                    <div class="card-header">
                        <div class="min-w-0">
                            <div class="font-mono text-xs font-semibold text-navy-700">{{ $m->code }}</div>
                            <div class="truncate text-sm font-semibold text-slate-800" title="{{ $m->name }}">{{ $m->name }}</div>
                            <div class="mt-0.5 flex flex-wrap gap-1">
                                <span class="badge bg-indigo-50 text-indigo-700">{{ $m->categoryLabel() ?? 'Type not set' }}</span>
                                @foreach ($onShifts->get($m->id, collect()) as $row)
                                    <span class="badge bg-slate-100 text-slate-700">{{ $row->shift_id ? ($shiftNames[$row->shift_id] ?? 'Shift') : 'Day' }} shift</span>
                                @endforeach
                            </div>
                        </div>
                        <span class="badge shrink-0 {{ $m->floorStatusTone() }}">{{ $m->floorStatusLabel() }}</span>
                    </div>
                    <div class="grid grid-cols-2 gap-3 px-5 py-4 text-sm">
                        <div>
                            <div class="text-xs text-slate-500">Ideal rate</div>
                            <div class="font-semibold">{{ $m->ideal_rate ? number_format((float) $m->ideal_rate).' pcs / hour' : 'Not set' }}</div>
                        </div>
                        <div>
                            <div class="text-xs text-slate-500">Actual rate (30 days)</div>
                            <div class="font-semibold">{{ $rate ? number_format($rate).' pcs / hour' : '—' }}
                                @if ($rate && $m->ideal_rate)<span class="text-xs font-normal text-slate-500">({{ round($rate * 100 / (float) $m->ideal_rate) }}%)</span>@endif
                            </div>
                        </div>
                        <div>
                            <div class="text-xs text-slate-500">Produced (30 days)</div>
                            <div class="font-semibold">{{ $s ? number_format((float) $s->qty) : 0 }} pcs</div>
                        </div>
                        <div>
                            <div class="text-xs text-slate-500">Electricity (30 days)</div>
                            <div class="font-semibold">{{ $s && $s->kwh ? number_format((float) $s->kwh, 1) : 0 }} kWh</div>
                        </div>
                    </div>
                    @module('production', 'edit')
                        <div class="space-y-3 border-t border-slate-200 px-5 py-3">
                            <div class="flex flex-wrap gap-1">
                                @foreach (Machine::FLOOR_STATUSES as $key => $label)
                                    <form method="POST" action="{{ route('production.machines.update', $m) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="status" value="{{ $key }}">
                                        <button class="btn btn-sm {{ $m->status === $key ? 'btn-primary' : 'btn-secondary' }}" @disabled($m->status === $key)>
                                            {{ ['active' => '▶ Run', 'paused' => '⏸ Pause', 'maintenance' => '🔧 Maintenance'][$key] }}
                                        </button>
                                    </form>
                                @endforeach
                            </div>
                            <form method="POST" action="{{ route('production.machines.update', $m) }}" class="flex items-center gap-2">
                                @csrf @method('PATCH')
                                <input name="ideal_rate" type="number" min="0" step="0.01" value="{{ $m->ideal_rate ? (float) $m->ideal_rate : '' }}" class="form-input w-28 text-right" aria-label="Ideal rate for {{ $m->code }}" placeholder="pcs / hour">
                                <span class="text-xs text-slate-500">pcs / hour</span>
                                <button class="btn btn-secondary btn-sm">Save rate</button>
                            </form>
                            <form method="POST" action="{{ route('production.machines.remove', $m) }}" data-confirm="Take {{ $m->code }} off every shift? Its past production stays recorded.">
                                @csrf @method('DELETE')
                                <button class="text-xs font-semibold text-red-600 hover:underline">Remove from all shifts</button>
                            </form>
                        </div>
                    @endmodule
                </div>
            @empty
                <div class="card p-8 text-center text-sm text-slate-500 md:col-span-2 xl:col-span-3">No machines in production yet. Add one below.</div>
            @endforelse
        </div>

        @module('production', 'edit')
            <form method="POST" action="{{ route('production.machines.add') }}" class="card">
                @csrf
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Add machines to every shift</h2>
                        <p class="text-xs text-slate-500">Added once, they appear on every shift sheet each day. To put a machine on one shift only, add it from that shift's sheet.</p>
                    </div>
                </div>
                @if ($available->isEmpty())
                    <p class="p-5 text-sm text-slate-500">All machines are already in production. Add new machines in <a href="{{ route('masters.machines.index') }}" class="font-semibold text-brand-600 hover:underline">Machine Master</a>.</p>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach ($available as $m)
                            <label class="flex flex-wrap items-center gap-3 px-5 py-2.5 hover:bg-slate-50">
                                <input type="checkbox" name="machine_ids[]" value="{{ $m->id }}" @checked(in_array($m->id, old('machine_ids', [])))>
                                <span class="min-w-0 flex-1"><span class="font-mono text-xs font-semibold">{{ $m->code }}</span> <span class="text-sm">{{ $m->name }}</span>
                                    @if ($m->status !== 'active')<span class="badge {{ $m->floorStatusTone() }}">{{ $m->floorStatusLabel() }}</span>@endif</span>
                                <input name="ideal_rate[{{ $m->id }}]" type="number" min="0" step="0.01" value="{{ old("ideal_rate.{$m->id}", $m->ideal_rate ? (float) $m->ideal_rate : '') }}" class="form-input w-32 text-right" placeholder="Ideal pcs/h" aria-label="Ideal rate for {{ $m->code }}">
                            </label>
                        @endforeach
                    </div>
                    <div class="flex items-center justify-between gap-3 border-t border-slate-200 px-5 py-3">
                        @error('machine_ids')<p class="form-error">{{ $message }}</p>@else<span class="text-xs text-slate-500">Ideal rate = pieces per hour the machine should make.</span>@enderror
                        <button class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add ticked machines</button>
                    </div>
                @endif
            </form>
        @endmodule
    </div>
@endsection
