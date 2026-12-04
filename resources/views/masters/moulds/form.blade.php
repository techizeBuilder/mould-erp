@extends('layouts.app')

@section('title', $mould->exists ? 'Edit Mould' : 'Add Mould')
@section('breadcrumb', 'Masters / Mould Master / '.($mould->exists ? $mould->code : 'Add'))

@php
    $machineOptions = $machines->map(fn ($m) => [
        'id' => $m->id,
        'label' => "{$m->code} – {$m->name}",
        'meta' => collect([$m->make, \App\Support\Capacity::range($m->min_capacity_ml, $m->max_capacity_ml)])->filter()->join(' · '),
        'kind' => $m->machine_type,
        'badge' => $m->typeLabel(),
        'badgeTone' => \App\Models\Mould::typeToneFor($m->machine_type),
    ])->all();
@endphp

@section('content')
    <form method="POST" enctype="multipart/form-data" action="{{ $mould->exists ? route('masters.moulds.update', $mould) : route('masters.moulds.store') }}" class="max-w-5xl space-y-6">
        @csrf
        @if ($mould->exists) @method('PUT') @endif

        <div class="card">
            <div class="card-header"><h2 class="card-title">Mould details</h2></div>
            <div class="grid gap-5 p-5 md:grid-cols-3">
                @php $section = 'md:col-span-3 flex items-center gap-3 pt-1 text-[11px] font-bold tracking-[0.12em] text-navy-700 uppercase'; @endphp
                <div>
                    <span class="form-label">Mould serial no.</span>
                    <div class="form-input bg-slate-50 font-mono text-slate-600">{{ $mould->code ?? $nextCode }}</div>
                    @unless ($mould->exists)<p class="mt-1 text-xs text-slate-500">Assigned automatically when saved.</p>@endunless
                </div>
                <div class="md:col-span-2">
                    <span class="form-label">Mould name <span class="text-red-600">*</span></span>
                    <div class="form-input bg-slate-50 font-semibold text-slate-800" data-mould-name>{{ $mould->name ?: '—' }}</div>
                    <p class="mt-1 text-xs text-slate-500">Generated automatically from type, volume, shape, neck, weight and cavities. Identical specs get a #2, #3… suffix.</p>
                </div>

                <div class="{{ $section }}">Specifications <span class="h-px flex-1 bg-slate-200"></span></div>
                <div>
                    <label for="mould_type" class="form-label">Mould type <span class="text-red-600">*</span></label>
                    <select id="mould_type" name="mould_type" required class="form-input">
                        <option value="">— Select —</option>
                        @foreach (\App\Models\Mould::TYPES as $value => $label)
                            <option value="{{ $value }}" @selected(old('mould_type', $mould->mould_type) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-500">Preform mould makes the preform; blow mould gives the final bottle/jar shape; injection mould makes caps and handles.</p>
                    @error('mould_type') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <x-shape-select label="Bottle / jar shape" :value="$mould->shape" />
                <x-capacity-input name="capacity" label="Bottle / jar volume" :ml="$mould->capacity_ml" placeholder="e.g. 500" />

                <x-neck-select class="md:col-span-2" label="Select Neck" empty-label="Default Neck" :value="$mould->neck_id" hint="Keep “Default Neck” for the neck that comes with the mould, or pick one from Neck Master." />
                <div>
                    <label for="height_mm" class="form-label">Height</label>
                    <div class="relative">
                        <input id="height_mm" name="height_mm" type="number" step="0.01" min="0" value="{{ old('height_mm', $mould->height_mm !== null ? \App\Support\Capacity::trim($mould->height_mm) : null) }}" class="form-input pr-12" placeholder="e.g. 210">
                        <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs font-semibold text-slate-400">mm</span>
                    </div>
                    @error('height_mm') <p class="form-error">{{ $message }}</p> @enderror
                </div>

                <div class="{{ $section }}">Plate, weight &amp; cavities <span class="h-px flex-1 bg-slate-200"></span></div>
                <div class="grid gap-5 rounded-xl border border-teal-200 bg-teal-50/40 p-4 md:col-span-3 md:grid-cols-3">
                    <x-plate-select :value="$mould->plate_id" type-input="mould_type" label="Plate" />
                    <div>
                        <label for="weight_grams" class="form-label">Weight</label>
                        <div class="relative">
                            <input id="weight_grams" name="weight_grams" type="number" step="0.01" min="0" value="{{ old('weight_grams', $mould->weight_grams !== null ? \App\Support\Capacity::trim($mould->weight_grams) : null) }}" class="form-input pr-10" placeholder="e.g. 18">
                            <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs font-semibold text-slate-400">g</span>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">Products start with this weight; existing products keep theirs.</p>
                        @error('weight_grams') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="cavities" class="form-label">No. of cavities <span class="text-red-600">*</span></label>
                        <input id="cavities" name="cavities" type="number" min="1" max="1000" value="{{ old('cavities', $mould->cavities) }}" required class="form-input">
                        @error('cavities') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="{{ $section }}">Status &amp; storage <span class="h-px flex-1 bg-slate-200"></span></div>
                <div>
                    <label for="status" class="form-label">Status <span class="text-red-600">*</span></label>
                    <select id="status" name="status" required class="form-input">
                        @foreach (\App\Models\Mould::STATUSES as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', $mould->status) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('status') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="location" class="form-label">Storage location</label>
                    <input id="location" name="location" value="{{ old('location', $mould->location) }}" maxlength="100" class="form-input" placeholder="e.g. Mould rack A-3">
                    <p class="mt-1 text-xs text-slate-500">Where the operator collects it from.</p>
                    @error('location') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <x-image-input label="Mould image" :url="$mould->imageUrl()" />

                <div class="md:col-span-3">
                    <label for="remarks" class="form-label">Remarks</label>
                    <textarea id="remarks" name="remarks" rows="3" maxlength="2000" class="form-input">{{ old('remarks', $mould->remarks) }}</textarea>
                    @error('remarks') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        @php $ownerType = old('owner_type', $mould->owner_type ?? 'company'); @endphp
        <div class="card card-indigo" data-owner-box>
            <div class="card-header">
                <div>
                    <h2 class="card-title">Mould owner</h2>
                    <p class="text-xs text-slate-500">Who the mould belongs to.</p>
                </div>
            </div>
            <div class="space-y-4 p-5">
                <div class="grid gap-3 sm:grid-cols-3">
                    @foreach (\App\Models\Mould::OWNER_TYPES as $value => $label)
                        <label class="flex cursor-pointer items-center gap-3 rounded-lg border border-slate-300 px-3.5 py-3 text-sm font-semibold text-slate-700 transition hover:border-brand-400 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 has-[:checked]:text-brand-700 has-[:checked]:ring-2 has-[:checked]:ring-brand-100">
                            <input type="radio" name="owner_type" value="{{ $value }}" class="h-4 w-4 accent-brand-600" @checked($ownerType === $value)>
                            <x-icon :name="['company' => 'home', 'client' => 'user', 'vendor' => 'tag'][$value]" class="h-4 w-4 opacity-70" />
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
                @error('owner_type') <p class="form-error">{{ $message }}</p> @enderror

                @php
                    $client = old('owner_customer_id') ? \App\Models\Customer::find(old('owner_customer_id')) : $mould->ownerCustomer;
                    $vendor = old('owner_ledger_id') ? \App\Models\Ledger::find(old('owner_ledger_id')) : $mould->ownerVendor;
                @endphp
                <div data-owner-panel="client" class="{{ $ownerType === 'client' ? '' : 'hidden' }} max-w-xl">
                    <x-search-picker name="owner_customer_id" :url="route('masters.moulds.owner-search', ['type' => 'client'])"
                                     label="Client <span class='text-red-600'>*</span>" placeholder="Search by mobile number or email"
                                     :value="$client?->id" :title="$client?->company_name"
                                     :meta="$client ? collect([$client->code, $client->contact_person, $client->phone, $client->email])->filter()->join(' · ') : null"
                                     :disabled="$ownerType !== 'client'" empty="No client matches. Add the client in Sales & CRM first." />
                    @error('owner_customer_id') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div data-owner-panel="vendor" class="{{ $ownerType === 'vendor' ? '' : 'hidden' }} max-w-xl">
                    <x-search-picker name="owner_ledger_id" :url="route('masters.moulds.owner-search', ['type' => 'vendor'])"
                                     label="Vendor rented from <span class='text-red-600'>*</span>" placeholder="Search vendor by name, mobile or email"
                                     :value="$vendor?->id" :title="$vendor?->name"
                                     :meta="$vendor ? collect([$vendor->code, $vendor->contact_person, $vendor->phone, $vendor->email])->filter()->join(' · ') : null"
                                     :disabled="$ownerType !== 'vendor'" empty="No vendor matches. Vendors are the Suppliers accounts in Accounts." />
                    <p class="mt-1 text-xs text-slate-500">From the Suppliers accounts in Accounts.</p>
                    @error('owner_ledger_id') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">Compatible machines</h2>
                    <p class="text-xs text-slate-500">Machines this mould can be fitted on. Only machines that suit the selected mould type are listed.</p>
                </div>
            </div>
            <div class="p-5">
                <x-checklist name="machine_ids[]" :options="$machineOptions" :selected="$selected"
                             filter-by="mould_type" :allowed="\App\Models\Mould::MACHINE_TYPES_FOR" empty="No machines yet — add them in Machine Master." />
                @error('machine_ids') <p class="form-error">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ $mould->exists ? route('masters.moulds.show', $mould) : route('masters.moulds.index') }}" class="btn btn-secondary">Cancel</a>
            <button class="btn btn-primary">{{ $mould->exists ? 'Save changes' : 'Create mould' }}</button>
        </div>
    </form>
@endsection

@push('scripts')
<script>
    // Live preview of the generated name — mirrors Mould::composeName().
    (() => {
        const form = document.querySelector('[data-mould-name]').closest('form');
        const out = form.querySelector('[data-mould-name]');
        const val = (name) => (form.elements[name]?.disabled ? '' : (form.elements[name]?.value || '').trim());
        const trim = (n) => String(Math.round(parseFloat(n) * 100) / 100);
        const types = @json(\App\Models\Mould::TYPES);

        const render = () => {
            let ml = parseFloat(val('capacity_value'));
            ml = isNaN(ml) ? null : (val('capacity_unit') === 'l' ? ml * 1000 : ml);
            const volume = ml ? (ml >= 1000 ? trim(ml / 1000) + ' L' : trim(ml) + ' ml') : '';
            const shapeSel = form.elements.shape;
            const shape = shapeSel.value === @json(\App\Models\Shape::NEW)
                ? val('new_shape').replace(/\s+/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())
                : (shapeSel.value ? shapeSel.selectedOptions[0].text : '');
            const neck = window.selectedNeck(), size = neck.size, weight = val('weight_grams'), cav = val('cavities');

            const name = [
                [volume, shape, types[val('mould_type')] || 'Mould'].filter(Boolean).join(' '),
                [size && parseFloat(size) ? trim(size) + ' mm' : '', neck.type].filter(Boolean).join(' '),
                weight && parseFloat(weight) ? trim(weight) + ' g' : '',
                cav && parseInt(cav) ? parseInt(cav) + ' Cav' : '',
            ].filter(Boolean).join(' – ');
            out.textContent = name;
        };

        form.addEventListener('input', render);
        form.addEventListener('change', render);
        render();
    })();

    // Mould owner: show the client / vendor picker for the chosen owner, and only post that one.
    (() => {
        const box = document.querySelector('[data-owner-box]');
        const sync = () => {
            const type = box.querySelector('input[name="owner_type"]:checked')?.value;
            box.querySelectorAll('[data-owner-panel]').forEach((panel) => {
                const on = panel.dataset.ownerPanel === type;
                panel.classList.toggle('hidden', !on);
                panel.querySelector('[data-picker-value]').disabled = !on;
            });
        };
        box.addEventListener('change', sync);
        sync();
    })();
</script>
@endpush
