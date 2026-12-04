@extends('layouts.app')

@section('title', 'Lead Finder search')
@section('breadcrumb', 'Sales & CRM / Lead Finder / Search')

@use('App\Models\Lead')
@use('App\Models\LeadSearch')

@php
    $total = count($search->queries);
    $current = $search->queries[$search->next_query] ?? null;
@endphp

@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <a href="{{ route('sales.lead-finder.index') }}" class="btn btn-secondary"><x-icon name="chevron-left" class="h-4 w-4" /> Lead Finder</a>
            @module('lead_finder', 'create')
                <div class="flex gap-2" id="search-actions">
                    @if ($search->isRunning())
                        <form method="POST" action="{{ route('sales.lead-finder.stop', $search) }}">@csrf<button class="btn border border-red-200 bg-white text-red-600 hover:bg-red-50">Stop search</button></form>
                    @elseif (in_array($search->status, ['limit', 'stopped', 'failed'], true) && $search->next_query < $total)
                        <form method="POST" action="{{ route('sales.lead-finder.resume', $search) }}">@csrf<button class="btn btn-primary"><x-icon name="refresh" class="h-4 w-4" /> Resume search</button></form>
                    @endif
                </div>
            @endmodule
        </div>

        <div class="card p-5">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <div class="text-lg font-bold text-navy-900">{{ $search->summary() }}</div>
                    <div class="text-sm text-slate-600">{{ implode(', ', $search->cities) }} — {{ $search->state }}</div>
                    <div class="text-xs text-slate-500">Started {{ $search->created_at->format('d M Y, H:i') }} by {{ $search->creator?->name }}</div>
                </div>
                <span class="badge {{ $search->statusBadge() }}" id="s-status">{{ LeadSearch::STATUSES[$search->status] ?? $search->status }}</span>
            </div>

            <div class="mt-4">
                <div class="mb-1 flex justify-between text-xs text-slate-500">
                    <span id="s-query">{{ $search->isRunning() && $current ? 'Searching: '.$current['text'] : '' }}</span>
                    <span><span id="s-done">{{ min($search->next_query, $total) }}</span> / {{ $total }} searches</span>
                </div>
                <div class="h-2.5 overflow-hidden rounded-full bg-slate-100"><div id="s-bar" class="h-full rounded-full bg-brand-500 transition-all" style="width: {{ $search->progress() }}%"></div></div>
            </div>

            <div class="mt-4 grid grid-cols-3 gap-3 text-center">
                <div class="rounded-lg bg-slate-50 px-3 py-2"><div class="text-xs text-slate-500">New businesses found</div><div class="font-display text-xl font-extrabold text-emerald-700" id="s-found">{{ $search->found_count }}</div></div>
                <div class="rounded-lg bg-slate-50 px-3 py-2"><div class="text-xs text-slate-500">Already found before</div><div class="font-display text-xl font-extrabold text-slate-600" id="s-dup">{{ $search->duplicate_count }}</div></div>
                <div class="rounded-lg bg-slate-50 px-3 py-2"><div class="text-xs text-slate-500">Today's limit used</div><div class="font-display text-xl font-extrabold" id="s-used">{{ $usedToday }} / {{ $limit }}</div></div>
            </div>

            <p class="mt-3 text-sm text-red-600 {{ $search->error ? '' : 'hidden' }}" id="s-error">{{ $search->error }}</p>
            @if ($search->status === 'limit')
                <p class="mt-3 text-sm text-amber-700">Today's limit was reached. Resume this search tomorrow to carry on where it stopped.</p>
            @endif
            <p class="mt-3 hidden text-sm text-slate-500" id="s-reload">Search finished — <a href="{{ request()->fullUrl() }}" class="font-semibold text-brand-600 underline">refresh the list</a>.</p>
        </div>

        @include('sales.lead-finder._found')
    </div>
@endsection

@if ($search->isRunning())
    @module('lead_finder', 'create')
    @push('scripts')
    <script>
    (() => {
        const url = @json(route('sales.lead-finder.step', $search));
        const token = document.querySelector('meta[name="csrf-token"]').content;
        const $ = id => document.getElementById(id);
        let lastFound = {{ $search->found_count }}, steps = 0, failures = 0;

        const run = async () => {
            let d;
            try {
                const r = await fetch(url, {method: 'POST', headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json'}});
                if (!r.ok) throw new Error(r.status);
                d = await r.json();
                failures = 0;
            } catch (e) {
                if (++failures >= 3) { $('s-error').textContent = 'Lost touch with the server. Refresh the page to carry on.'; $('s-error').classList.remove('hidden'); return; }
                return setTimeout(run, 3000);
            }
            $('s-status').textContent = d.label;
            $('s-query').textContent = d.running && d.query ? 'Searching: ' + d.query : '';
            $('s-done').textContent = d.done;
            $('s-bar').style.width = d.progress + '%';
            $('s-found').textContent = d.found;
            $('s-dup').textContent = d.duplicates;
            $('s-used').textContent = d.usedToday + ' / ' + d.limit;
            if (d.error) { $('s-error').textContent = d.error; $('s-error').classList.remove('hidden'); }

            // Show new businesses as they come in: reload the list every few searches while it is short.
            steps++;
            if (!d.running) return location.reload();
            if (d.found !== lastFound && lastFound < 50 && steps % 3 === 0) { lastFound = d.found; return location.reload(); }
            setTimeout(run, 400);
        };
        run();
    })();
    </script>
    @endpush
    @endmodule
@endif
