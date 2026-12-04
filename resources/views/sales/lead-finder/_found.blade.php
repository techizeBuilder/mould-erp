@use('App\Models\FoundLead')
@use('App\Models\Lead')

{{-- Found businesses: filters, tick boxes and bulk actions. Needs $found (paginator), $known (phone key → lead / customer). --}}
@php $status = request('status', $search ? 'all' : 'new'); @endphp
<div class="card overflow-hidden">
    <div class="card-header flex-wrap gap-3">
        <h2 class="card-title">{{ $search ? 'Businesses found by this search' : 'Found businesses' }} <span class="ml-1 text-sm font-normal text-slate-500">({{ $found->total() }})</span></h2>
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input name="q" value="{{ request('q') }}" class="form-input w-56" placeholder="Name, phone, address">
            <select name="status" class="form-input w-auto" aria-label="Status">
                <option value="all" @selected($status === 'all')>Any status</option>
                @foreach (FoundLead::STATUSES as $k => $label)
                    <option value="{{ $k }}" @selected($status === $k)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="type" class="form-input w-auto" aria-label="Business type">
                <option value="">Any business type</option>
                @foreach (Lead::INDUSTRIES as $k => $label)
                    <option value="{{ $k }}" @selected(request('type') === $k)>{{ $label }}</option>
                @endforeach
            </select>
            @if (! empty($cities) && $cities->count() > 1)
                <select name="city" class="form-input w-auto" aria-label="City">
                    <option value="">Any city</option>
                    @foreach ($cities as $c)<option @selected(request('city') === $c)>{{ $c }}</option>@endforeach
                </select>
            @endif
            <label class="flex items-center gap-1.5 text-sm text-slate-600"><input type="checkbox" name="phone" value="1" @checked(request()->boolean('phone')) class="h-4 w-4 accent-brand-600"> With phone</label>
            <button class="btn btn-secondary">Filter</button>
        </form>
    </div>

    @module('lead_finder', 'edit')
        <form method="POST" action="{{ route('sales.lead-finder.bulk') }}" id="bulk-form" class="flex flex-wrap items-center gap-2 border-b border-slate-100 bg-slate-50 px-5 py-2.5">
            @csrf
            <span class="text-sm text-slate-600"><span data-ticked>0</span> ticked</span>
            <button name="action" value="add" class="btn btn-primary py-1.5 text-sm" data-needs-tick disabled><x-icon name="user-plus" class="h-4 w-4" /> Add to Leads</button>
            <button name="action" value="ignore" class="btn btn-secondary py-1.5 text-sm" data-needs-tick disabled>Ignore</button>
            @if ($status === 'ignored' || $status === 'all')
                <button name="action" value="restore" class="btn btn-secondary py-1.5 text-sm" data-needs-tick disabled>Bring back</button>
            @endif
            @error('ids') <span class="form-error">{{ $message }}</span> @enderror
        </form>
    @endmodule

    <div class="overflow-x-auto">
        <table class="table-classic">
            <thead>
            <tr>
                <th class="w-8">@module('lead_finder', 'edit')<input type="checkbox" data-tick-all class="h-4 w-4 accent-brand-600" aria-label="Tick all">@endmodule</th>
                <th>Business</th><th>Phone</th><th>Location</th><th>Rating</th><th>Found for</th><th>Status</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($found as $f)
                @php $knownAs = $known[$f->phoneKey()] ?? null; @endphp
                <tr class="{{ $f->status === 'ignored' ? 'opacity-60' : '' }}">
                    <td>@module('lead_finder', 'edit')@if ($f->status !== 'added')<input type="checkbox" name="ids[]" value="{{ $f->id }}" form="bulk-form" data-tick class="h-4 w-4 accent-brand-600" aria-label="Tick {{ $f->name }}">@endif @endmodule</td>
                    <td class="max-w-72">
                        <div class="font-semibold text-slate-800">{{ $f->name }}</div>
                        <div class="text-xs text-slate-500">{{ $f->category }}</div>
                        <div class="mt-0.5 flex flex-wrap gap-x-3 text-xs">
                            @if ($f->website)<a href="{{ $f->website }}" target="_blank" rel="noopener noreferrer" class="text-brand-600 hover:underline">Website</a>@endif
                            @if ($f->maps_url)<a href="{{ $f->maps_url }}" target="_blank" rel="noopener noreferrer" class="text-brand-600 hover:underline">Google Maps</a>@endif
                        </div>
                    </td>
                    <td class="whitespace-nowrap">
                        @if ($f->phone)
                            <a href="tel:{{ preg_replace('/[^0-9+]/', '', $f->phone) }}" class="font-mono text-sm">{{ $f->phone }}</a>
                        @else
                            <span class="text-xs text-slate-400">No phone</span>
                        @endif
                        @if ($knownAs && $f->status !== 'added')<div><span class="badge bg-amber-100 text-amber-800" title="This phone number is already on file">Already: {{ $knownAs }}</span></div>@endif
                    </td>
                    <td class="max-w-64 text-sm">
                        <div class="font-semibold">{{ $f->city }}@if ($f->pincode) <span class="font-normal text-slate-500">{{ $f->pincode }}</span>@endif</div>
                        <div class="line-clamp-2 text-xs text-slate-500" title="{{ $f->address }}">{{ $f->address }}</div>
                    </td>
                    <td class="whitespace-nowrap text-sm">@if ($f->rating)<span class="font-semibold">★ {{ number_format($f->rating, 1) }}</span> <span class="text-xs text-slate-500">({{ number_format((int) $f->reviews) }})</span>@else <span class="text-slate-400">—</span>@endif</td>
                    <td class="text-xs">
                        @if ($f->business_type)<div class="font-semibold text-slate-700">{{ Lead::INDUSTRIES[$f->business_type] ?? $f->business_type }}</div>@endif
                        <div class="text-slate-500">{{ $f->keyword }}</div>
                    </td>
                    <td class="whitespace-nowrap">
                        @if ($f->status === 'added' && $f->lead)
                            <a href="{{ route('sales.leads.show', $f->lead) }}" class="badge bg-emerald-100 text-emerald-800 hover:bg-emerald-200">Lead {{ $f->lead->code }}</a>
                        @else
                            <span class="badge {{ $f->status === 'ignored' ? 'bg-slate-100 text-slate-500' : 'bg-sky-100 text-sky-800' }}">{{ FoundLead::STATUSES[$f->status] ?? $f->status }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-10 text-center text-sm text-slate-500">{{ $search && $search->isRunning() ? 'Searching… businesses appear here as they are found.' : 'No businesses here.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($found->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $found->links() }}</div>@endif
</div>

@push('scripts')
<script>
(() => {
    const ticks = () => [...document.querySelectorAll('[data-tick]')];
    const sync = () => {
        const n = ticks().filter(t => t.checked).length;
        document.querySelectorAll('[data-ticked]').forEach(el => el.textContent = n);
        document.querySelectorAll('[data-needs-tick]').forEach(b => b.disabled = n === 0);
    };
    document.addEventListener('change', e => {
        if (e.target.matches('[data-tick-all]')) ticks().forEach(t => t.checked = e.target.checked);
        if (e.target.matches('[data-tick], [data-tick-all]')) sync();
    });
    sync();
})();
</script>
@endpush
