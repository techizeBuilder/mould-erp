{{--
    One product line on a machine's sheet row: the product (picked with its picture), pieces, running hours and the raw
    materials used for it. $n = the row's field prefix, $i = this line's key, $line = [id, source, quantity, hours,
    materials: [[item, qty]], touched, auto], $pick(value) = [label, sub, img] for the chosen product.
    Rendered with $n = "__ROW__" and $i = "__LINE__" as the template the "+ Add product" button copies.
--}}
@php
    [$pLabel, $pSub, $pImg] = $pick($line['source'] ?? '');
    $mats = array_values(array_filter((array) ($line['materials'] ?? []), fn ($l) => ($l['item'] ?? '') !== '' || ($l['qty'] ?? '') !== '')) ?: [['item' => '', 'qty' => '']];
    $ln = "{$n}[lines][{$i}]";
@endphp
<div class="relative rounded-lg border border-slate-200 bg-white p-2 shadow-sm" data-pline data-key="{{ $i }}">
    <input type="hidden" name="{{ $ln }}[id]" value="{{ $line['id'] ?? '' }}">
    @if ($canSave)
        <button type="button" class="absolute top-1.5 right-1.5 rounded p-0.5 text-slate-300 hover:bg-red-50 hover:text-red-600" data-del-pline title="Remove this product"><x-icon name="x" class="h-4 w-4" /></button>
    @endif
    <div class="grid gap-2 pr-6 sm:grid-cols-[minmax(15rem,1fr)_7.5rem_6.5rem]">
        <div class="min-w-0">
            <div data-ppick>
                <input type="hidden" name="{{ $ln }}[source]" value="{{ $line['source'] ?? '' }}" data-source @disabled(! $canSave)>
                <button type="button" class="form-input flex w-full items-center gap-2 py-1.5 text-left" data-ppick-open aria-label="Product on {{ $code }}" @disabled(! $canSave)>
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-md bg-slate-100 ring-1 ring-slate-200" data-ppick-thumb>
                        @if ($pImg)<img src="{{ $pImg }}" alt="" class="h-full w-full cursor-zoom-in object-contain" data-zoom="{{ $pImg }}" data-zoom-caption="{{ $pLabel }}">@else<x-icon name="cube" class="h-4 w-4 text-slate-400" />@endif
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold {{ $pLabel ? 'text-slate-800' : 'text-slate-400' }}" data-ppick-label>{{ $pLabel ?: '— Select product —' }}</span>
                        <span class="block truncate text-xs text-slate-500" data-ppick-sub>{{ $pSub }}</span>
                    </span>
                    <x-icon name="chevron-down" class="h-4 w-4 shrink-0 text-slate-400" />
                </button>
            </div>
            @error("$errKey.source")<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <input name="{{ $ln }}[quantity]" type="number" min="0" step="1" value="{{ $line['quantity'] ?? '' }}" placeholder="0" class="form-input py-1.5 text-right text-lg font-bold" data-qty aria-label="Pieces made on {{ $code }}" @disabled(! $canSave)>
            <div class="mt-0.5 text-right text-xs" data-rate>—</div>
            @error("$errKey.quantity")<p class="form-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <input name="{{ $ln }}[hours]" type="number" min="0" max="24" step="0.01" value="{{ $line['hours'] ?? '' }}" placeholder="0" class="form-input py-1.5 text-right text-sm font-semibold" data-hours @if (! empty($line['touched'])) data-touched @endif aria-label="Running hours on {{ $code }}" @disabled(! $canSave)>
            <div class="mt-0.5 text-right text-[11px] text-slate-500">running h</div>
            @error("$errKey.hours")<p class="form-error">{{ $message }}</p>@enderror
        </div>
    </div>

    <div class="mt-2 border-t border-dashed border-slate-200 pt-2">
        <div class="space-y-1.5" data-mats data-name="{{ $ln }}[materials]" @if (! empty($line['auto'])) data-auto @endif>
            @foreach ($mats as $j => $l)
                @php $item = $matById->get((int) ($l['item'] ?? 0)); @endphp
                <div class="flex items-center gap-1.5" data-line>
                    <select name="{{ $ln }}[materials][{{ $j }}][item]" class="form-input min-w-0 flex-1 py-1 text-sm" data-item data-fill="tpl-material" aria-label="Raw material on {{ $code }}" @disabled(! $canSave)>
                        <option value="">— Raw material —</option>
                        @if ($item)<option value="{{ $item->id }}" selected>{{ $item->name }}</option>@endif
                    </select>
                    <input name="{{ $ln }}[materials][{{ $j }}][qty]" type="number" min="0" step="0.001" value="{{ $l['qty'] ?? '' }}" placeholder="0" class="form-input w-24 py-1 text-right text-sm" data-mqty aria-label="Quantity" @disabled(! $canSave)>
                    <span class="w-8 text-xs text-slate-500" data-unit>{{ $item?->unit }}</span>
                    @if ($canSave)<button type="button" class="text-slate-300 hover:text-red-600" data-del-line title="Remove this material"><x-icon name="x" class="h-4 w-4" /></button>@endif
                </div>
            @endforeach
        </div>
        @error("$errKey.materials")<p class="form-error">{{ $message }}</p>@enderror
        @if ($canSave)<button type="button" class="mt-1 text-xs font-semibold text-brand-600 hover:underline" data-add-line>+ Add raw material</button>@endif
    </div>
</div>
