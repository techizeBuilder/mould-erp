<div class="grid items-start gap-3 md:grid-cols-[10rem_1fr_1fr_auto]" data-contact-row>
    <select name="contacts[{{ $i }}][role]" class="form-input" aria-label="Role">
        @foreach (\App\Models\LeadContact::ROLES as $value => $label)
            <option value="{{ $value }}" @selected(($row['role'] ?? 'owner') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <div>
        <input name="contacts[{{ $i }}][name]" value="{{ $row['name'] ?? '' }}" maxlength="100" class="form-input" placeholder="Name" aria-label="Contact name">
        @error("contacts.$i.name") <p class="form-error">{{ $message }}</p> @enderror
    </div>
    <div>
        <input name="contacts[{{ $i }}][phone]" value="{{ $row['phone'] ?? '' }}" maxlength="20" class="form-input" placeholder="Mobile number" aria-label="Contact number">
        @error("contacts.$i.phone") <p class="form-error">{{ $message }}</p> @enderror
    </div>
    <button type="button" class="btn btn-sm border border-red-200 bg-white text-red-600 hover:bg-red-50" data-contact-delete title="Remove contact"><x-icon name="trash" class="h-4 w-4" /></button>
</div>
