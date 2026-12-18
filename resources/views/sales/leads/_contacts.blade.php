{{-- Owner / manager and other people to reach at this company. --}}
@php
    $rows = old('contacts_present')
        ? array_values(old('contacts', []))
        : ($lead->exists ? $lead->contacts->map(fn ($c) => $c->only(['role', 'name', 'phone']))->all() : []);
@endphp
<div class="card" data-contacts>
    <input type="hidden" name="contacts_present" value="1">
    <div class="card-header">
        <div>
            <h2 class="card-title">Owner / manager contacts</h2>
            <p class="text-xs text-slate-500">Add as many people as you need, each with their number.</p>
        </div>
        <button type="button" class="btn btn-secondary btn-sm" data-contact-add><x-icon name="plus" class="h-4 w-4" /> Add contact</button>
    </div>
    <div class="space-y-3 p-5" data-contact-rows>
        @foreach ($rows as $i => $row)
            @include('sales.leads._contact-row', ['i' => $i, 'row' => $row])
        @endforeach
    </div>
    <template data-contact-template>
        @include('sales.leads._contact-row', ['i' => '__I__', 'row' => []])
    </template>
</div>

@push('scripts')
<script>
    (() => {
        const card = document.querySelector('[data-contacts]');
        const rows = card.querySelector('[data-contact-rows]');
        let next = 1000;
        card.querySelector('[data-contact-add]').addEventListener('click', () => {
            rows.insertAdjacentHTML('beforeend', card.querySelector('[data-contact-template]').innerHTML.replaceAll('__I__', next++));
        });
        rows.addEventListener('click', (e) => e.target.closest('[data-contact-delete]')?.closest('[data-contact-row]').remove());
    })();
</script>
@endpush
