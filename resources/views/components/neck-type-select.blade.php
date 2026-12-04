{{--
    Neck type dropdown: Short Neck, Long Neck, Pet Cap (plus other types already in use), and
    "Other" which reveals a box to type a new type. Posts {name} and, for Other, {name}_other.
    window.neckTypeValue(name) gives the chosen or typed type (for name previews).
--}}
@props(['name' => 'neck_type', 'value' => null, 'label' => 'Neck type', 'disabled' => false])
@php
    use App\Models\Neck;

    $options = Neck::typeOptions();
    $chosen = old($name, $value);
    $other = old("{$name}_other");
    // A saved type that isn't listed (shouldn't happen, but just in case) shows as "Other" with its text.
    if ($chosen && $chosen !== Neck::OTHER && ! in_array($chosen, $options, true)) {
        [$other, $chosen] = [$chosen, Neck::OTHER];
    }
    $isOther = $chosen === Neck::OTHER;
@endphp
<div {{ $attributes }} data-neck-type>
    <label for="{{ $name }}" class="form-label">{{ $label }}</label>
    <select id="{{ $name }}" name="{{ $name }}" class="form-input" @disabled($disabled) data-neck-type-select>
        <option value="">— Select —</option>
        @foreach ($options as $type)
            <option value="{{ $type }}" @selected($chosen === $type)>{{ $type }}</option>
        @endforeach
        <option value="{{ Neck::OTHER }}" @selected($isOther)>Other (enter new)…</option>
    </select>
    <input id="{{ $name }}_other" name="{{ $name }}_other" value="{{ $other }}" maxlength="50"
           class="form-input mt-2 {{ $isOther ? '' : 'hidden' }}" placeholder="Type the new neck type" @disabled($disabled || ! $isOther) data-neck-type-other>
    @error($name) <p class="form-error">{{ $message }}</p> @enderror
    @error("{$name}_other") <p class="form-error">{{ $message }}</p> @enderror
</div>

@once
    @push('scripts')
    <script>
        window.neckTypeValue = (name) => {
            const select = document.getElementById(name);
            if (!select) return '';
            return select.value === @json(Neck::OTHER) ? document.getElementById(name + '_other').value.trim() : select.value;
        };

        document.querySelectorAll('[data-neck-type]').forEach((box) => {
            const select = box.querySelector('[data-neck-type-select]');
            const other = box.querySelector('[data-neck-type-other]');
            select.addEventListener('change', () => {
                const on = select.value === @json(Neck::OTHER);
                other.classList.toggle('hidden', !on);
                other.disabled = !on || select.disabled;
                other.required = on;
                if (on) other.focus();
            });
        });
    </script>
    @endpush
@endonce
