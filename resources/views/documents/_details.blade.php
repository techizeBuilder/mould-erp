{{-- The optional printed details, section by section. Expects $sections (PrintFields::sections()) and $details. --}}
@foreach ($sections as $heading => $fields)
    @php $filled = collect($fields)->contains(fn ($f) => filled(old('details.'.$f['key'], $details[$f['key']] ?? null)) || $errors->has('details.'.$f['key'])); @endphp
    <details class="card" @if ($loop->first || $filled) open @endif>
        <summary class="cursor-pointer px-5 py-4 font-semibold text-navy-900">{{ $heading }}</summary>
        <div class="grid gap-4 border-t border-slate-100 p-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($fields as $f)
                @php
                    $id = 'detail-'.$f['key'];
                    $value = old('details.'.$f['key'], $details[$f['key']] ?? null);
                @endphp
                <div class="{{ $f['type'] === 'textarea' ? 'sm:col-span-2 lg:col-span-3' : '' }}">
                    <label for="{{ $id }}" class="form-label">{{ $f['label'] }}</label>
                    @if ($f['type'] === 'textarea')
                        <textarea id="{{ $id }}" name="details[{{ $f['key'] }}]" rows="2" maxlength="{{ $f['max'] }}" class="form-input">{{ $value }}</textarea>
                    @else
                        <input id="{{ $id }}" name="details[{{ $f['key'] }}]" type="{{ $f['type'] }}" value="{{ $value }}" @if ($f['type'] === 'text') maxlength="{{ $f['max'] }}" @endif class="form-input">
                    @endif
                    @error('details.'.$f['key']) <p class="form-error">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
    </details>
@endforeach
