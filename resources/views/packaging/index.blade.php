@extends('layouts.app')

@section('title', 'Packaging')
@section('breadcrumb', 'Production / Packaging')

@use('App\Models\Product')
@use('App\Models\StockItem')

@php
    $fmt = fn ($n) => number_format((float) $n);
    $canPack = auth()->user()->canModule('packaging', 'create');
    $canUndo = auth()->user()->canModule('packaging', 'delete');
    // For the pack form: each waiting product with its orders, pieces per pack and picture.
    $waitingJs = $waiting->mapWithKeys(fn ($w) => [$w['product']->id => [
        'name' => $w['product']->name, 'qty' => $w['qty'], 'ppp' => $w['product']->pieces_per_pack, 'img' => $w['product']->imageUrl(),
        'orders' => $w['orders'],
    ]]);
    $oldMaterials = array_values(array_filter((array) old('materials', []), fn ($l) => ($l['item'] ?? '') !== '' || ($l['qty'] ?? '') !== '')) ?: [['item' => '', 'qty' => '']];
@endphp

@section('content')
    <div class="space-y-5">
        @include('production._tabs')

        {{-- Waiting for packing --}}
        <div class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 bg-gradient-to-r from-teal-500 to-emerald-600 px-5 py-3 text-white">
                <div>
                    <h2 class="font-display text-lg font-extrabold">Waiting for packing</h2>
                    <p class="text-xs text-white/85">Pieces approved by Quality Check. They go into finished stock once packed.</p>
                </div>
                <span class="rounded-lg bg-white/25 px-3 py-1 text-lg font-extrabold tabular-nums">{{ $fmt($waiting->sum('qty')) }} <span class="text-xs">pcs</span></span>
            </div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Product</th><th>Type</th><th>Order-wise</th><th class="text-right">To pack</th><th>Approved since</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($waiting as $w)
                        @php $p = $w['product']; @endphp
                        <tr>
                            <td>
                                <div class="flex items-center gap-3">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-md bg-slate-100 ring-1 ring-slate-200">
                                        @if ($img = $p->imageUrl())<img src="{{ $img }}" alt="" class="h-full w-full cursor-zoom-in object-contain" data-zoom="{{ $img }}" data-zoom-caption="{{ $p->name }}">@else<x-icon name="cube" class="h-4 w-4 text-slate-400" />@endif
                                    </span>
                                    <span><span class="block text-sm font-semibold text-slate-800">{{ $p->name }}</span><span class="font-mono text-xs text-slate-500">{{ $p->code }}</span></span>
                                </div>
                            </td>
                            <td><span class="badge bg-violet-100 text-violet-800">{{ Product::TYPES[$p->product_type] ?? ucfirst((string) $p->product_type) }}</span></td>
                            <td class="text-xs">@foreach ($w['orders'] as $o)<div><span class="{{ $o['id'] === 'stock' ? 'text-slate-500' : 'font-mono font-semibold text-navy-800' }}">{{ $o['label'] }}</span>: <strong>{{ $fmt($o['qty']) }}</strong></div>@endforeach</td>
                            <td class="text-right text-lg font-bold tabular-nums text-teal-700">{{ $fmt($w['qty']) }}</td>
                            <td class="text-sm whitespace-nowrap">{{ $w['since']?->format('d M Y') }}</td>
                            <td class="text-right">@if ($canPack)<button type="button" class="btn btn-sm bg-teal-600 text-white hover:bg-teal-700" data-pack="{{ $p->id }}"><x-icon name="box" class="h-4 w-4" /> Pack</button>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-sm text-slate-500">Nothing waiting for packing. Pieces approved in Quality Check appear here.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Pack --}}
        @if ($canPack && $waiting->isNotEmpty())
            <form method="POST" action="{{ route('packaging.store') }}" class="card overflow-hidden" id="pack-form">
                @csrf
                <div class="border-b border-teal-100 bg-gradient-to-r from-teal-50 to-white px-5 py-3">
                    <h2 class="card-title flex items-center gap-2"><x-icon name="box" class="h-5 w-5 text-teal-600" /> Pack and store</h2>
                    <p class="text-xs text-slate-500">Pieces are taken from the oldest approved lots first. Packing material is taken out of Inventory; the packed pieces go into finished stock.</p>
                </div>
                <div class="grid gap-4 p-5 lg:grid-cols-2">
                    <div class="space-y-4">
                        <div class="flex items-start gap-3">
                            <span class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-slate-100 ring-1 ring-slate-200" data-pick-img><x-icon name="cube" class="h-6 w-6 text-slate-400" /></span>
                            <div class="min-w-0 flex-1">
                                <label class="form-label" for="product_id">Product</label>
                                <select id="product_id" name="product_id" class="form-input" required data-product>
                                    <option value="">— Select product —</option>
                                    @foreach ($waiting as $w)
                                        <option value="{{ $w['product']->id }}" @selected((int) old('product_id', $pick) === $w['product']->id)>{{ $w['product']->name }} — {{ $fmt($w['qty']) }} pcs to pack</option>
                                    @endforeach
                                </select>
                                @error('product_id')<p class="form-error">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <div>
                            <label class="form-label" for="order">From</label>
                            <select id="order" name="order" class="form-input" data-order data-old="{{ old('order') }}"><option value="">Any (oldest first)</option></select>
                        </div>
                        <div class="grid grid-cols-3 gap-3">
                            <div>
                                <label class="form-label" for="quantity">Pieces packed</label>
                                <input id="quantity" name="quantity" type="number" min="1" step="1" value="{{ old('quantity') }}" class="form-input text-right text-lg font-bold" required data-qty>
                                <p class="mt-0.5 text-xs text-slate-500" data-max></p>
                                @error('quantity')<p class="form-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="form-label" for="pieces_per_pack">Pieces / pack</label>
                                <input id="pieces_per_pack" name="pieces_per_pack" type="number" min="1" step="1" value="{{ old('pieces_per_pack') }}" class="form-input text-right" data-ppp>
                            </div>
                            <div>
                                <label class="form-label" for="packs">Packs</label>
                                <input id="packs" name="packs" type="number" min="1" step="1" value="{{ old('packs') }}" class="form-input text-right" data-packs>
                                <p class="mt-0.5 text-xs text-slate-500">cartons / bags</p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div>
                            <span class="form-label">Packing material used <span class="font-normal text-slate-500">(taken out of Inventory)</span></span>
                            <div class="space-y-1.5" data-mats>
                                @foreach ($oldMaterials as $j => $l)
                                    <div class="flex items-center gap-1.5" data-mat>
                                        <select name="materials[{{ $j }}][item]" class="form-input min-w-0 flex-1 py-1.5 text-sm" data-item aria-label="Packing material">
                                            <option value="">— Packing material —</option>
                                            @foreach ($materials->groupBy('kind') as $kind => $items)
                                                <optgroup label="{{ StockItem::KINDS[$kind] ?? $kind }}">
                                                    @foreach ($items as $i)<option value="{{ $i->id }}" data-unit="{{ $i->unit }}" @selected((string) ($l['item'] ?? '') === (string) $i->id)>{{ $i->name }} ({{ StockItem::qty($i->quantity) }} {{ $i->unit }} in stock)</option>@endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>
                                        <input name="materials[{{ $j }}][qty]" type="number" min="0" step="0.001" value="{{ $l['qty'] ?? '' }}" placeholder="0" class="form-input w-28 py-1.5 text-right text-sm" aria-label="Quantity used">
                                        <span class="w-12 text-xs text-slate-500" data-unit></span>
                                        <button type="button" class="text-slate-300 hover:text-red-600" data-del-mat title="Remove"><x-icon name="x" class="h-4 w-4" /></button>
                                    </div>
                                @endforeach
                            </div>
                            @error('materials')<p class="form-error">{{ $message }}</p>@enderror
                            <button type="button" class="mt-1 text-xs font-semibold text-brand-600 hover:underline" data-add-mat>+ Add packing material</button>
                            @if ($materials->isEmpty())
                                <p class="mt-1 text-xs text-amber-700">No packing material in Inventory yet. Add items of kind "Packing Material" in <a href="{{ route('inventory.items.index') }}" class="font-semibold underline">Inventory</a>.</p>
                            @endif
                        </div>
                        <div>
                            <label class="form-label" for="storage_place">Stored at</label>
                            <input id="storage_place" name="storage_place" value="{{ old('storage_place') }}" maxlength="150" list="places" class="form-input" placeholder="e.g. Godown A – Rack 3" required>
                            <datalist id="places">@foreach ($places as $pl)<option value="{{ $pl }}">@endforeach</datalist>
                            @error('storage_place')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="form-label" for="packed_on">Packed on</label>
                                <input id="packed_on" name="packed_on" type="date" value="{{ old('packed_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input">
                            </div>
                            <div>
                                <label class="form-label" for="remarks">Remarks</label>
                                <input id="remarks" name="remarks" value="{{ old('remarks') }}" maxlength="500" class="form-input" placeholder="Optional">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="flex justify-end border-t border-slate-100 bg-slate-50 px-5 py-3">
                    <button class="btn bg-teal-600 text-white hover:bg-teal-700"><x-icon name="check" class="h-4 w-4" /> Pack and add to stock</button>
                </div>
            </form>
        @endif

        {{-- What was packed --}}
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <div><label class="form-label" for="from">From</label><input id="from" type="date" name="from" value="{{ $from->toDateString() }}" class="form-input w-auto"></div>
            <div><label class="form-label" for="to">To</label><input id="to" type="date" name="to" value="{{ $to->toDateString() }}" class="form-input w-auto"></div>
            <div><label class="form-label" for="f-product">Product</label>
                <select id="f-product" name="product" class="form-input w-auto"><option value="">All</option>@foreach ($products as $p)<option value="{{ $p->id }}" @selected((int) request('product') === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
            <div><label class="form-label" for="f-place">Stored at</label><input id="f-place" name="place" value="{{ request('place') }}" list="places" class="form-input w-auto" placeholder="Any place"></div>
            <button class="btn btn-secondary">Show</button>
        </form>

        <div class="card overflow-hidden">
            <div class="border-b border-slate-100 px-5 py-3"><h2 class="card-title">Packed, {{ $from->format('d M') }} – {{ $to->format('d M Y') }}</h2></div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Packing</th><th>Product</th><th>Order</th><th class="text-right">Pieces</th><th class="text-right">Packs</th><th>Packing material</th><th>Stored at</th><th>By</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($packings as $pk)
                        <tr>
                            <td class="whitespace-nowrap"><span class="font-mono text-xs font-bold text-navy-800">{{ $pk->code() }}</span><div class="text-xs text-slate-500">{{ $pk->packed_on->format('d M Y') }}</div></td>
                            <td class="text-sm font-semibold">{{ $pk->product?->name }}</td>
                            <td class="font-mono text-xs">{{ $pk->salesOrder?->code ?? '—' }}</td>
                            <td class="text-right font-bold tabular-nums">{{ $fmt($pk->quantity) }}</td>
                            <td class="text-right tabular-nums">{{ $pk->packs ? $fmt($pk->packs) : '—' }}@if ($pk->pieces_per_pack)<div class="text-[11px] text-slate-500">× {{ $fmt($pk->pieces_per_pack) }} pcs</div>@endif</td>
                            <td class="text-xs">@forelse ($pk->materials as $m)<div>{{ $m->item?->name }}: <strong>{{ StockItem::qty($m->quantity) }}</strong> {{ $m->item?->unit }}</div>@empty <span class="text-slate-400">—</span>@endforelse</td>
                            <td><span class="badge bg-teal-50 text-teal-800">{{ $pk->storage_place }}</span>@if ($pk->remarks)<div class="text-[11px] text-slate-500">{{ $pk->remarks }}</div>@endif</td>
                            <td class="text-sm">{{ $pk->creator?->name }}</td>
                            <td class="text-right">
                                @if ($canUndo)
                                    <form method="POST" action="{{ route('packaging.destroy', $pk) }}" data-confirm="Undo {{ $pk->code() }}? {{ $fmt($pk->quantity) }} pcs leave finished stock and wait for packing again; the packing material goes back to Inventory.">
                                        @csrf @method('DELETE')
                                        <button class="text-xs font-semibold text-red-600 hover:underline">Undo</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-6 text-center text-sm text-slate-500">Nothing packed in these dates.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($packings->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $packings->links() }}</div>@endif
        </div>

        {{-- Where it was stored --}}
        @if ($byPlace->isNotEmpty())
            <div class="card overflow-hidden">
                <div class="border-b border-slate-100 px-5 py-3">
                    <h2 class="card-title">Place of storage, {{ $from->format('d M') }} – {{ $to->format('d M Y') }}</h2>
                    <p class="text-xs text-slate-500">What was packed into each place in these dates (dispatches are not taken off here; see Inventory for stock on hand).</p>
                </div>
                <div class="grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($byPlace as $place => $rows)
                        <div class="rounded-xl border border-teal-200 bg-teal-50/50 p-3">
                            <div class="mb-1 flex items-center justify-between gap-2"><span class="font-bold text-teal-900">{{ $place }}</span><span class="text-xs text-teal-700">{{ $fmt($rows->sum('qty')) }} pcs</span></div>
                            @foreach ($rows as $r)
                                <div class="flex justify-between gap-2 text-sm"><span class="truncate">{{ $r->product?->name }}</span><span class="tabular-nums font-semibold">{{ $fmt($r->qty) }}@if ($r->packs)<span class="text-xs font-normal text-slate-500"> · {{ $fmt($r->packs) }} packs</span>@endif</span></div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    {{-- Picture viewer --}}
    <div class="fixed inset-0 z-[60] hidden items-center justify-center bg-slate-900/80 p-6 backdrop-blur-sm" id="zoom-box" role="dialog" aria-modal="true" aria-label="Product picture">
        <figure class="relative max-h-full max-w-4xl">
            <button type="button" class="absolute -top-3 -right-3 rounded-full bg-white p-1.5 text-slate-700 shadow-lg hover:bg-slate-100" data-zoom-close aria-label="Close"><x-icon name="x" class="h-5 w-5" /></button>
            <img src="" alt="" class="max-h-[80vh] max-w-full rounded-xl bg-white object-contain p-2 shadow-2xl" data-zoom-img>
            <figcaption class="mt-2 text-center text-sm font-semibold text-white" data-zoom-caption></figcaption>
        </figure>
    </div>
@endsection

@push('scripts')
<script>
    (() => {
        // Picture viewer.
        const zoomBox = document.getElementById('zoom-box');
        document.addEventListener('click', (e) => {
            const z = e.target.closest('[data-zoom]');
            if (!z) return;
            e.preventDefault();
            zoomBox.querySelector('[data-zoom-img]').src = z.dataset.zoom;
            zoomBox.querySelector('[data-zoom-caption]').textContent = z.dataset.zoomCaption || '';
            zoomBox.classList.replace('hidden', 'flex');
        });
        zoomBox.addEventListener('click', (e) => { if (e.target === zoomBox || e.target.closest('[data-zoom-close]')) zoomBox.classList.replace('flex', 'hidden'); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') zoomBox.classList.replace('flex', 'hidden'); });

        const form = document.getElementById('pack-form');
        if (!form) return;
        const waiting = @json($waitingJs);
        const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const product = form.querySelector('[data-product]'), order = form.querySelector('[data-order]'), qty = form.querySelector('[data-qty]');
        const ppp = form.querySelector('[data-ppp]'), packs = form.querySelector('[data-packs]'), max = form.querySelector('[data-max]'), img = form.querySelector('[data-pick-img]');
        const noImg = img.innerHTML;
        let packsTyped = !!packs.value;

        const available = () => {
            const w = waiting[product.value];
            if (!w) return 0;
            if (!order.value) return w.qty;
            return (w.orders.find((o) => String(o.id) === order.value) || { qty: 0 }).qty;
        };
        const autoPacks = () => {
            const q = parseInt(qty.value || '0', 10), p = parseInt(ppp.value || '0', 10);
            if (!packsTyped && q > 0 && p > 0) packs.value = Math.ceil(q / p);
        };
        const showAvailable = (fillQty) => {
            const a = available();
            qty.max = a || '';
            max.textContent = a ? `${a.toLocaleString('en-IN')} pcs waiting` : '';
            if (fillQty) qty.value = a || '';
            autoPacks();
        };
        const onProduct = (fresh) => {
            const w = waiting[product.value];
            order.innerHTML = '<option value="">Any (oldest first)</option>' + (w && w.orders.length > 1
                ? w.orders.map((o) => `<option value="${esc(o.id)}">${esc(o.label)} — ${Number(o.qty).toLocaleString('en-IN')} pcs</option>`).join('') : '');
            if (!fresh && order.dataset.old) order.value = order.dataset.old;
            img.innerHTML = w?.img ? `<img src="${esc(w.img)}" alt="" class="h-full w-full cursor-zoom-in object-contain" data-zoom="${esc(w.img)}" data-zoom-caption="${esc(w.name)}">` : noImg;
            if (fresh) { ppp.value = w?.ppp || ''; packsTyped = false; packs.value = ''; }
            showAvailable(fresh);
        };
        product.addEventListener('change', () => onProduct(true));
        order.addEventListener('change', () => showAvailable(true));
        qty.addEventListener('input', autoPacks);
        ppp.addEventListener('input', autoPacks);
        packs.addEventListener('input', () => { packsTyped = !!packs.value; });
        if (product.value) onProduct(!qty.value);

        // "Pack" buttons in the waiting list fill the form.
        document.querySelectorAll('[data-pack]').forEach((b) => b.addEventListener('click', () => {
            product.value = b.dataset.pack;
            onProduct(true);
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
            qty.focus({ preventScroll: true });
        }));

        // Packing material lines.
        const mats = form.querySelector('[data-mats]');
        let n = 1000;
        const unitOf = (line) => { const s = line.querySelector('[data-item]'); line.querySelector('[data-unit]').textContent = s.options[s.selectedIndex]?.dataset.unit || ''; };
        mats.querySelectorAll('[data-mat]').forEach(unitOf);
        mats.addEventListener('change', (e) => { if (e.target.matches('[data-item]')) unitOf(e.target.closest('[data-mat]')); });
        mats.addEventListener('click', (e) => {
            const del = e.target.closest('[data-del-mat]');
            if (!del) return;
            const line = del.closest('[data-mat]');
            if (mats.querySelectorAll('[data-mat]').length > 1) line.remove();
            else { line.querySelector('[data-item]').value = ''; line.querySelector('input').value = ''; unitOf(line); }
        });
        form.querySelector('[data-add-mat]').addEventListener('click', () => {
            const line = mats.querySelector('[data-mat]').cloneNode(true), i = n++;
            const s = line.querySelector('[data-item]'), q = line.querySelector('input');
            s.name = `materials[${i}][item]`; q.name = `materials[${i}][qty]`; s.value = ''; q.value = ''; unitOf(line);
            mats.appendChild(line);
            s.focus();
        });
    })();
</script>
@endpush
