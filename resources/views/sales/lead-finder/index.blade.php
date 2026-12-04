@extends('layouts.app')

@section('title', 'Lead Finder')
@section('breadcrumb', 'Sales & CRM / Lead Finder')

@use('App\Models\Lead')
@use('App\Models\LeadSearch')
@use('App\Support\LeadFinder')

@php
    $left = max(0, $limit - $usedToday);
    $oldTypes = old('business_types', []);
    $oldKeywords = old('keywords', []);
    $oldState = old('state', config('company.state') && isset($states[config('company.state')]) ? config('company.state') : '');
    $oldCities = old('cities', []);
@endphp

@section('content')
    <div class="space-y-6">
        @if (! $configured)
            <div class="flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" />
                <div>Google Places isn't set up yet, so searches can't run.
                    @superadmin <a href="{{ route('admin.settings.index', ['section' => 'google']) }}" class="font-semibold underline">Add the API key in Settings</a>. @else Ask the Super Admin to add the API key in Settings. @endsuperadmin
                </div>
            </div>
        @endif

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="card px-4 py-3">
                <div class="text-xs text-slate-500">Found today</div>
                <div class="font-display text-xl font-extrabold">{{ $usedToday }} <span class="text-sm font-semibold text-slate-400">/ {{ $limit }}</span></div>
                <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full {{ $left ? 'bg-brand-500' : 'bg-amber-500' }}" style="width: {{ min(100, $usedToday / max(1, $limit) * 100) }}%"></div></div>
            </div>
            <div class="card px-4 py-3"><div class="text-xs text-slate-500">Left for today</div><div class="font-display text-xl font-extrabold {{ $left ? 'text-emerald-700' : 'text-amber-700' }}">{{ $left }}</div></div>
            <div class="card px-4 py-3"><div class="text-xs text-slate-500">Waiting to review</div><div class="font-display text-xl font-extrabold">{{ (int) ($counts['new'] ?? 0) }}</div></div>
            <div class="card px-4 py-3"><div class="text-xs text-slate-500">Added to Leads</div><div class="font-display text-xl font-extrabold text-emerald-700">{{ (int) ($counts['added'] ?? 0) }}</div></div>
        </div>

        <div class="grid gap-6 xl:grid-cols-[1fr_22rem]">
            @module('lead_finder', 'create')
            <form method="POST" action="{{ route('sales.lead-finder.store') }}" class="card" id="finder-form" autocomplete="off">
                @csrf
                <div class="card-header"><h2 class="card-title flex items-center gap-2"><x-icon name="search" class="h-5 w-5" /> New search</h2></div>
                <div class="space-y-5 p-5">
                    <div>
                        <span class="form-label">1. Target businesses</span>
                        <div class="flex flex-wrap gap-2">
                            @foreach (Lead::INDUSTRIES as $key => $label)
                                @continue($key === 'other')
                                <label class="cursor-pointer" title="Searches: {{ implode(', ', LeadFinder::SEARCH_TERMS[$key] ?? []) }}">
                                    <input type="checkbox" name="business_types[]" value="{{ $key }}" class="peer sr-only" @checked(in_array($key, $oldTypes, true)) data-type data-terms="{{ count(LeadFinder::SEARCH_TERMS[$key] ?? []) }}">
                                    <span class="inline-block rounded-full border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-600 peer-checked:border-brand-600 peer-checked:bg-brand-600 peer-checked:text-white hover:border-brand-400">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-1 text-xs text-slate-500">Each type searches its usual words (hover to see them). Pick none to search only your own keywords.</p>
                    </div>

                    <div>
                        <label class="form-label" for="kw-input">2. Keywords <span class="font-normal text-slate-500">(optional)</span></label>
                        <div class="form-input flex min-h-[2.6rem] flex-wrap items-center gap-1.5 py-1.5" data-tags="keywords">
                            @foreach ($oldKeywords as $kw)
                                <span class="inline-flex items-center gap-1 rounded bg-brand-50 px-2 py-0.5 text-sm font-semibold text-brand-700" data-tag>{{ $kw }}<input type="hidden" name="keywords[]" value="{{ $kw }}"><button type="button" class="text-brand-400 hover:text-red-600" data-untag aria-label="Remove">×</button></span>
                            @endforeach
                            <input id="kw-input" class="min-w-48 flex-1 border-0 p-0.5 text-sm outline-none focus:ring-0" placeholder="Type and press Enter, e.g. juice manufacturer, honey packer">
                        </div>
                        @error('keywords') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-4 sm:grid-cols-[16rem_1fr]">
                        <div>
                            <label class="form-label" for="state">3. State <span class="text-red-600">*</span></label>
                            <select id="state" name="state" class="form-input" required>
                                <option value="">Choose a state</option>
                                @foreach ($states as $state => $list)
                                    <option @selected($oldState === $state)>{{ $state }}</option>
                                @endforeach
                            </select>
                            @error('state') <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <div class="mb-1.5 flex items-center justify-between">
                                <span class="form-label mb-0">4. Cities <span class="text-red-600">*</span></span>
                                <span class="flex gap-3 text-xs font-semibold"><button type="button" class="text-brand-600 hover:underline" data-cities-all>Select all</button><button type="button" class="text-slate-500 hover:underline" data-cities-none>Clear</button></span>
                            </div>
                            <div class="flex flex-wrap gap-1.5" id="city-list"><span class="text-sm text-slate-400">Choose a state first.</span></div>
                            <div class="mt-2 flex gap-2">
                                <input id="city-other" class="form-input py-1.5 text-sm" placeholder="Another city or area, then Add">
                                <button type="button" class="btn btn-secondary py-1.5 text-sm" data-city-add>Add</button>
                            </div>
                            @error('cities') <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                        <p class="text-sm text-slate-600" id="plan-note">Pick businesses or keywords, a state and cities.</p>
                        <button class="btn btn-primary" @disabled(! $configured || ! $left)><x-icon name="search" class="h-4 w-4" /> Find leads</button>
                    </div>
                    @unless ($left)<p class="text-sm text-amber-700">Today's limit of {{ $limit }} leads is used up. You can search again tomorrow.</p>@endunless
                </div>
            </form>
            @else
                <div class="card p-5 text-sm text-slate-600">You can review found businesses below. Running new searches needs the Lead Finder "Create" right.</div>
            @endmodule

            <div class="card self-start">
                <div class="card-header"><h2 class="card-title">Recent searches</h2></div>
                <ul class="divide-y divide-slate-100">
                    @forelse ($searches as $s)
                        <li>
                            <a href="{{ route('sales.lead-finder.show', $s) }}" class="block px-4 py-3 hover:bg-slate-50">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="truncate text-sm font-semibold text-slate-800">{{ $s->summary() }}</span>
                                    <span class="badge shrink-0 {{ $s->statusBadge() }}">{{ $s->isRunning() ? $s->progress().'%' : (LeadSearch::STATUSES[$s->status] ?? $s->status) }}</span>
                                </div>
                                <div class="mt-0.5 truncate text-xs text-slate-500">{{ implode(', ', $s->cities) }}, {{ $s->state }}</div>
                                <div class="text-xs text-slate-500">{{ $s->found_count }} found · {{ $s->created_at->format('d M, H:i') }} · {{ $s->creator?->name }}</div>
                            </a>
                        </li>
                    @empty
                        <li class="px-4 py-6 text-center text-sm text-slate-500">No searches yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        @include('sales.lead-finder._found')
    </div>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('finder-form');
    if (!form) return;
    const STATES = @json($states);
    const MAX = {{ LeadFinder::MAX_QUERIES }};
    const LEFT = {{ $left }};
    let chosen = new Set(@json(array_values($oldCities)));
    const list = document.getElementById('city-list');
    const state = document.getElementById('state');
    const esc = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    const drawCities = () => {
        const names = [...new Set([...(STATES[state.value] || []), ...chosen])];
        list.innerHTML = state.value ? names.map(c => `
            <label class="cursor-pointer">
                <input type="checkbox" name="cities[]" value="${esc(c)}" class="peer sr-only" ${chosen.has(c) ? 'checked' : ''} data-city>
                <span class="inline-block rounded border border-slate-300 bg-white px-2.5 py-1 text-sm text-slate-600 peer-checked:border-teal-600 peer-checked:bg-teal-600 peer-checked:text-white hover:border-teal-400">${esc(c)}</span>
            </label>`).join('') : '<span class="text-sm text-slate-400">Choose a state first.</span>';
        plan();
    };

    const plan = () => {
        const terms = [...form.querySelectorAll('[data-type]:checked')].reduce((n, t) => n + Number(t.dataset.terms), 0)
            + form.querySelectorAll('input[name="keywords[]"]').length;
        const n = terms * chosen.size;
        const note = document.getElementById('plan-note');
        if (!n) { note.textContent = 'Pick businesses or keywords, a state and cities.'; note.className = 'text-sm text-slate-600'; return; }
        note.textContent = n > MAX
            ? `${n} searches (${chosen.size} cities × ${terms} keywords) is too many — at most ${MAX}. Pick fewer.`
            : `${n} Google searches (${chosen.size} cities × ${terms} keywords). Stops at today's ${LEFT} remaining leads.`;
        note.className = 'text-sm ' + (n > MAX ? 'font-semibold text-red-600' : 'text-slate-600');
    };

    state.addEventListener('change', () => { chosen = new Set(); drawCities(); });
    list.addEventListener('change', e => { if (e.target.matches('[data-city]')) { e.target.checked ? chosen.add(e.target.value) : chosen.delete(e.target.value); plan(); } });
    form.querySelector('[data-cities-all]').addEventListener('click', () => { (STATES[state.value] || []).forEach(c => chosen.add(c)); drawCities(); });
    form.querySelector('[data-cities-none]').addEventListener('click', () => { chosen = new Set(); drawCities(); });
    const other = document.getElementById('city-other');
    const addCity = () => { const v = other.value.trim(); if (v && state.value) { chosen.add(v); other.value = ''; drawCities(); } else if (!state.value) state.focus(); };
    form.querySelector('[data-city-add]').addEventListener('click', addCity);
    other.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); addCity(); } });
    form.querySelectorAll('[data-type]').forEach(t => t.addEventListener('change', plan));

    // Keyword tags.
    const box = form.querySelector('[data-tags]');
    const kw = document.getElementById('kw-input');
    const addTags = () => {
        kw.value.split(',').map(v => v.trim()).filter(Boolean).forEach(v => {
            if ([...box.querySelectorAll('input[name="keywords[]"]')].some(i => i.value.toLowerCase() === v.toLowerCase())) return;
            const tag = document.createElement('span');
            tag.className = 'inline-flex items-center gap-1 rounded bg-brand-50 px-2 py-0.5 text-sm font-semibold text-brand-700';
            tag.dataset.tag = '';
            tag.innerHTML = `${esc(v)}<input type="hidden" name="keywords[]" value="${esc(v)}"><button type="button" class="text-brand-400 hover:text-red-600" data-untag aria-label="Remove">×</button>`;
            box.insertBefore(tag, kw);
        });
        kw.value = '';
        plan();
    };
    kw.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ',') { e.preventDefault(); addTags(); }
        if (e.key === 'Backspace' && !kw.value) { box.querySelector('[data-tag]:last-of-type')?.remove(); plan(); }
    });
    kw.addEventListener('blur', addTags);
    box.addEventListener('click', e => { if (e.target.matches('[data-untag]')) { e.target.closest('[data-tag]').remove(); plan(); } else kw.focus(); });
    form.addEventListener('submit', addTags);

    drawCities();
})();
</script>
@endpush
