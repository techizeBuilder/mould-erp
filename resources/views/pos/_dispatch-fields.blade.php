{{--
    Dispatch details for a gate pass, as dispatch[...] fields. $values: current values (old input or the saved pass).
    Used in the POS bill form and on the bill page. Vehicle fields show only when a vehicle carries the goods.
--}}
@php
    $v = fn (string $key, $default = null) => old("dispatch.$key", $values[$key] ?? $default);
    $modes = \App\Models\Dispatch::MODES;
    $vehicleModes = \App\Models\Dispatch::VEHICLE_MODES;
@endphp
<div class="grid grid-cols-2 gap-2" data-dispatch-fields data-vehicle-modes='@json($vehicleModes)'>
    <div class="col-span-2">
        <label class="form-label" for="{{ $idPrefix ?? 'd' }}-mode">Goods leave by</label>
        <select id="{{ $idPrefix ?? 'd' }}-mode" name="dispatch[mode]" class="form-input" data-dispatch-mode data-dispatch-input>
            @foreach ($modes as $key => $label)<option value="{{ $key }}" @selected($v('mode', 'customer_vehicle') === $key)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <div data-for-vehicle>
        <label class="form-label" for="{{ $idPrefix ?? 'd' }}-vehicle">Vehicle no. <span class="text-red-600">*</span></label>
        <input id="{{ $idPrefix ?? 'd' }}-vehicle" name="dispatch[vehicle_number]" value="{{ $v('vehicle_number') }}" maxlength="20" class="form-input font-mono uppercase" placeholder="MH12AB1234" data-dispatch-input data-dispatch-vehicle>
    </div>
    <div>
        <label class="form-label" for="{{ $idPrefix ?? 'd' }}-packages">Packages</label>
        <input id="{{ $idPrefix ?? 'd' }}-packages" name="dispatch[packages]" type="number" min="1" step="1" value="{{ $v('packages') }}" class="form-input" placeholder="Cartons / bags" data-dispatch-input data-dispatch-packages>
    </div>
    <div>
        <label class="form-label" for="{{ $idPrefix ?? 'd' }}-driver">Driver / carrier name</label>
        <input id="{{ $idPrefix ?? 'd' }}-driver" name="dispatch[driver_name]" value="{{ $v('driver_name') }}" maxlength="100" class="form-input" data-dispatch-input>
    </div>
    <div>
        <label class="form-label" for="{{ $idPrefix ?? 'd' }}-dphone">Driver mobile</label>
        <input id="{{ $idPrefix ?? 'd' }}-dphone" name="dispatch[driver_phone]" value="{{ $v('driver_phone') }}" maxlength="20" class="form-input" inputmode="tel" data-dispatch-input>
    </div>
    <div data-for-transport>
        <label class="form-label" for="{{ $idPrefix ?? 'd' }}-transporter">Transporter / courier <span class="text-red-600" data-transporter-star>*</span></label>
        <input id="{{ $idPrefix ?? 'd' }}-transporter" name="dispatch[transporter_name]" value="{{ $v('transporter_name') }}" maxlength="150" class="form-input" data-dispatch-input>
    </div>
    <div data-for-transport>
        <label class="form-label" for="{{ $idPrefix ?? 'd' }}-lr">LR / docket no.</label>
        <input id="{{ $idPrefix ?? 'd' }}-lr" name="dispatch[lr_number]" value="{{ $v('lr_number') }}" maxlength="60" class="form-input" data-dispatch-input>
    </div>
    <div class="col-span-2">
        <label class="form-label" for="{{ $idPrefix ?? 'd' }}-eway">E-way bill no.</label>
        <input id="{{ $idPrefix ?? 'd' }}-eway" name="dispatch[eway_bill_number]" value="{{ $v('eway_bill_number') }}" maxlength="14" inputmode="numeric" class="form-input font-mono" placeholder="12 digits" data-dispatch-input>
        <p class="mt-1 {{ ($ewayWarn ?? false) ? '' : 'hidden' }} text-xs font-semibold text-amber-700" data-eway-hint>Bill is over ₹{{ number_format(\App\Models\Dispatch::EWAY_LIMIT) }}: an e-way bill is normally needed to move these goods.</p>
    </div>
    <div class="col-span-2">
        <label class="form-label" for="{{ $idPrefix ?? 'd' }}-shipto">Deliver to</label>
        <textarea id="{{ $idPrefix ?? 'd' }}-shipto" name="dispatch[ship_to]" rows="2" maxlength="1000" class="form-input" placeholder="Customer's delivery address" data-dispatch-input data-dispatch-shipto>{{ $v('ship_to') }}</textarea>
    </div>
    <div class="col-span-2">
        <input name="dispatch[note]" value="{{ $v('note') }}" maxlength="300" class="form-input" placeholder="Note for the gate (optional)" aria-label="Note for the gate" data-dispatch-input>
    </div>
</div>

@once
    @push('scripts')
    <script>
        // Show vehicle fields only when a vehicle carries the goods; transporter fields for transporter / courier.
        document.querySelectorAll('[data-dispatch-fields]').forEach((box) => {
            const vehicleModes = JSON.parse(box.dataset.vehicleModes), mode = box.querySelector('[data-dispatch-mode]');
            const paint = () => {
                const m = mode.value, vehicle = vehicleModes.includes(m), transport = m === 'transporter' || m === 'courier';
                box.querySelectorAll('[data-for-vehicle]').forEach((el) => el.classList.toggle('hidden', !vehicle));
                box.querySelectorAll('[data-for-transport]').forEach((el) => el.classList.toggle('hidden', !transport));
                box.querySelector('[data-transporter-star]').classList.toggle('hidden', m !== 'transporter');
                const plate = box.querySelector('[data-dispatch-vehicle]');
                if (!plate.disabled) plate.required = vehicle;
            };
            mode.addEventListener('change', paint);
            box.addEventListener('dispatch:paint', paint);
            paint();
        });
    </script>
    @endpush
@endonce
