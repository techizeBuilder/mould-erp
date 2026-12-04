{{--
    Plate dropdown: "Default Plate", the saved plates (each with the weight / cavities it gives), and
    "+ Add new plate name…". Picking a plate or typing a new name opens a popup asking whether the
    mould's weight and cavities stay or change; the answer is written into the inputs named by
    weight-input / cavity-input (element ids). Posts plate_id (id, '' = default, __new) + new_plate_name.
--}}
@props(['value' => null, 'weightInput' => 'weight_grams', 'cavityInput' => 'cavities', 'typeInput' => null, 'mouldType' => null, 'exclude' => null, 'label' => 'Plate'])
@php
    use App\Models\MouldPlate;
    use App\Support\Capacity;

    $new = MouldPlate::NEW;
    $current = (string) old('plate_id', $value);
    $plates = MouldPlate::options();
@endphp
<div {{ $attributes }} data-plate-select data-weight-input="{{ $weightInput }}" data-cavity-input="{{ $cavityInput }}" data-type-input="{{ $typeInput }}" data-mould-type="{{ $mouldType }}">
    <label for="plate_id" class="form-label">{{ $label }}</label>
    <select id="plate_id" name="plate_id" class="form-input" data-plate-dropdown>
        <option value="" data-name="Default Plate" @selected($current === '')>Default Plate</option>
        @foreach ($plates as $plate)
            @continue((string) $plate->id === (string) $exclude)
            <option value="{{ $plate->id }}" data-name="{{ $plate->name }}" data-type="{{ $plate->mould_type }}"
                    data-weight="{{ $plate->weight_grams !== null ? Capacity::trim($plate->weight_grams) : '' }}" data-cavities="{{ $plate->cavities }}"
                    @selected($current === (string) $plate->id)>{{ $plate->name }}{{ $plate->specLabel() ? ' — '.$plate->specLabel() : '' }}</option>
        @endforeach
        <option value="{{ $new }}" data-name="" @selected($current === $new)>+ Add new plate name…</option>
    </select>

    <div class="mt-2 {{ $current === $new ? '' : 'hidden' }}" data-plate-new>
        <input id="new_plate_name" name="new_plate_name" value="{{ old('new_plate_name') }}" maxlength="100" class="form-input" placeholder="Type the new plate name, e.g. Plate B" @disabled($current !== $new)>
    </div>
    <p class="mt-1 text-xs text-slate-500">
        Weight and cavities follow the plate.
        <button type="button" class="font-semibold text-brand-600 hover:underline" data-plate-ask>Update weight &amp; cavities…</button>
    </p>
    @error('plate_id') <p class="form-error">{{ $message }}</p> @enderror
    @error('new_plate_name') <p class="form-error">{{ $message }}</p> @enderror

    <dialog class="m-auto w-[calc(100%-2rem)] max-w-lg overflow-hidden rounded-2xl border-0 p-0 shadow-2xl backdrop:bg-navy-950/50 backdrop:backdrop-blur-sm" data-plate-dialog>
        <div class="border-b border-slate-200 bg-gradient-to-r from-teal-50 to-white px-6 py-4">
            <h3 class="text-lg font-bold text-navy-900">Plate: <span data-dlg-name></span></h3>
            <p class="text-sm text-slate-500">Does this plate change the mould's weight and cavities?</p>
        </div>
        <div class="space-y-4 px-6 py-5">
            @foreach (['weight' => ['Weight', 'g', 'step="0.01" min="0.01"'], 'cavities' => ['Cavities', 'cav', 'step="1" min="1" max="1000"']] as $key => [$title, $unit, $attrs])
                <fieldset class="rounded-xl border border-slate-200 p-4" data-dlg-field="{{ $key }}">
                    <legend class="px-1 text-sm font-bold text-slate-700">{{ $title }}</legend>
                    <label class="flex items-center gap-2 py-1 text-sm text-slate-700">
                        <input type="radio" form="plate-dialog-detached" name="dlg_{{ $key }}_mode" value="keep" class="h-4 w-4 accent-brand-600"> Keep same <span class="text-slate-500" data-dlg-current></span>
                    </label>
                    <label class="flex flex-wrap items-center gap-2 py-1 text-sm text-slate-700">
                        <input type="radio" form="plate-dialog-detached" name="dlg_{{ $key }}_mode" value="update" class="h-4 w-4 accent-brand-600"> Update to
                        <span class="relative">
                            <input type="number" form="plate-dialog-detached" {!! $attrs !!} class="form-input w-32 py-1.5 pr-10" data-dlg-input>
                            <span class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-xs font-semibold text-slate-400">{{ $unit }}</span>
                        </span>
                    </label>
                    <p class="form-error hidden" data-dlg-error></p>
                </fieldset>
            @endforeach
        </div>
        <div class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 px-6 py-3">
            <button type="button" class="btn btn-secondary" data-dlg-cancel>Cancel</button>
            <button type="button" class="btn btn-primary" data-dlg-apply>Apply</button>
        </div>
    </dialog>
</div>

@once
    @push('scripts')
    <script>
        document.querySelectorAll('[data-plate-select]').forEach((box) => {
            const NEW = @json($new);
            const q = (s) => box.querySelector(s);
            const select = q('[data-plate-dropdown]'), newBox = q('[data-plate-new]'), newName = newBox.querySelector('input');
            const dialog = q('[data-plate-dialog]');
            const form = box.closest('form');
            const target = { weight: document.getElementById(box.dataset.weightInput), cavities: document.getElementById(box.dataset.cavityInput) };
            const typeInput = box.dataset.typeInput ? document.getElementById(box.dataset.typeInput) : null;
            const num = (v) => (v === '' || v == null || isNaN(parseFloat(v)) ? null : parseFloat(v));
            const fmt = { weight: (v) => (v == null ? 'not set' : `${v} g`), cavities: (v) => (v == null ? 'not set' : `${v} cav`) };
            let previous = select.value;

            // Only plates for the chosen mould type (plus untyped ones) are offered.
            const filter = () => {
                const type = typeInput ? typeInput.value : box.dataset.mouldType;
                [...select.options].forEach((o) => {
                    o.hidden = !!(type && o.dataset.type && o.dataset.type !== type && o.value !== select.value);
                });
            };

            const toggleNew = () => {
                const adding = select.value === NEW;
                newBox.classList.toggle('hidden', !adding);
                newName.disabled = !adding;
                newName.required = adding;
            };

            const ask = () => {
                const option = select.selectedOptions[0];
                const adding = select.value === NEW;
                const name = adding ? newName.value.trim() : option.dataset.name;
                if (adding && !name) { newName.focus(); return; }
                dialog.querySelector('[data-dlg-name]').textContent = name;

                ['weight', 'cavities'].forEach((key) => {
                    const fs = dialog.querySelector(`[data-dlg-field="${key}"]`);
                    const current = num(target[key].value);
                    const plateValue = adding ? null : num(option.dataset[key]);
                    fs.querySelector('[data-dlg-current]').textContent = `(${fmt[key](current)})`;
                    fs.querySelector('[data-dlg-input]').value = plateValue ?? '';
                    const update = plateValue != null && plateValue !== current;
                    fs.querySelector(`input[value="${update ? 'update' : 'keep'}"]`).checked = true;
                    fs.querySelector('[data-dlg-error]').classList.add('hidden');
                });
                dialog.showModal();
                const first = dialog.querySelector('input[value="update"]:checked')?.closest('fieldset').querySelector('[data-dlg-input]');
                (first || dialog.querySelector('[data-dlg-apply]')).focus();
            };

            select.addEventListener('change', () => {
                filter();
                toggleNew();
                if (select.value === NEW) { newName.focus(); }
                else if (select.value !== '') { ask(); }
            });
            newName.addEventListener('change', () => { if (newName.value.trim()) ask(); });
            newName.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); newName.blur(); } });
            q('[data-plate-ask]').addEventListener('click', ask);
            typeInput?.addEventListener('change', filter);

            // Typing in "Update to" picks that choice.
            dialog.querySelectorAll('[data-dlg-input]').forEach((input) => input.addEventListener('input', () => {
                input.closest('fieldset').querySelector('input[value="update"]').checked = true;
            }));

            dialog.querySelector('[data-dlg-apply]').addEventListener('click', () => {
                let ok = true;
                const values = {};
                ['weight', 'cavities'].forEach((key) => {
                    const fs = dialog.querySelector(`[data-dlg-field="${key}"]`);
                    const err = fs.querySelector('[data-dlg-error]');
                    err.classList.add('hidden');
                    if (fs.querySelector('input[value="update"]').checked) {
                        const v = num(fs.querySelector('[data-dlg-input]').value);
                        if (v == null || v <= 0 || (key === 'cavities' && !Number.isInteger(v))) {
                            err.textContent = key === 'weight' ? 'Enter the new weight in grams.' : 'Enter the new number of cavities.';
                            err.classList.remove('hidden');
                            ok = false;
                        } else values[key] = v;
                    }
                });
                if (!ok) return;
                Object.entries(values).forEach(([key, v]) => {
                    target[key].value = v;
                    target[key].dispatchEvent(new Event('input', { bubbles: true }));
                });
                previous = select.value;
                dialog.close();
            });

            // Cancelling a plate pick goes back to the plate chosen before; a typed name stays.
            const cancel = () => {
                if (select.value !== NEW && select.value !== previous) {
                    select.value = previous;
                    filter();
                    toggleNew();
                }
                dialog.close();
            };
            dialog.querySelector('[data-dlg-cancel]').addEventListener('click', cancel);
            dialog.addEventListener('cancel', (e) => { e.preventDefault(); cancel(); });

            form?.addEventListener('keydown', (e) => { if (dialog.open && e.key === 'Enter') e.preventDefault(); });

            filter();
            toggleNew();
        });
    </script>
    @endpush
@endonce
