{{-- Bulk bar of a list page, plus the script that drives it and the row dropdowns. --}}
@props(['list'])
@php
    $d = \App\Support\ListActions::get($list);
    $canStatus = $d['apply'] && \App\Support\ListActions::allows($d, 'edit');
    $canDelete = $d['delete'] && \App\Support\ListActions::allows($d, 'delete');
@endphp
@if ($canStatus || $canDelete)
    @if ($errors->hasAny(['ids', 'status', 'lost_reason']))
        <p class="form-error px-5 pt-3">{{ $errors->first('ids') ?: $errors->first('status') ?: $errors->first('lost_reason') }}</p>
    @endif
    <form method="POST" action="{{ route('list-actions.bulk', $list) }}" data-list-bulk class="flex flex-wrap items-center gap-2 border-b border-slate-200 bg-slate-50/60 px-5 py-2.5 print:hidden">
        @csrf
        <span class="mr-1 text-sm font-semibold text-slate-600"><span data-list-count>0</span> selected</span>
        @if ($canStatus)
            <select name="status" class="form-input w-auto py-1.5 text-sm" aria-label="Status for selected">
                <option value="">— Status —</option>
                @foreach ($d['options'](null) as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
            </select>
            @foreach ($d['needs'] as $status => [$field, $choices])
                <select name="{{ $field }}" class="form-input hidden w-auto py-1.5 text-sm" data-bulk-need="{{ $status }}" aria-label="Reason">
                    <option value="">— Why? —</option>
                    @foreach ($choices as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                </select>
            @endforeach
            <button name="action" value="status" class="btn btn-secondary btn-sm" data-list-needs>Update status</button>
        @endif
        @if ($canDelete)
            <button name="action" value="delete" class="btn btn-sm border border-red-200 bg-white text-red-600 hover:bg-red-50" data-list-needs data-list-delete><x-icon name="trash" class="h-4 w-4" /> Delete selected</button>
        @endif
    </form>
@endif

@once
    @push('scripts')
        <form method="POST" id="list-status-form" class="hidden">@csrf @method('PATCH')</form>
        <script>
            (function () {
                const boxes = () => [...document.querySelectorAll('[data-list-check]:not(:disabled)')];
                const picked = () => boxes().filter((b) => b.checked);
                const all = document.querySelector('[data-list-all], [data-check-all]');
                const bulk = document.querySelector('[data-list-bulk]');
                const refresh = () => {
                    const n = picked().length;
                    if (!bulk) return;
                    bulk.querySelector('[data-list-count]').textContent = n;
                    bulk.querySelectorAll('[data-list-needs]').forEach((b) => { b.disabled = n === 0; });
                    if (all) { all.checked = n > 0 && n === boxes().length; all.indeterminate = n > 0 && n < boxes().length; }
                };
                all?.addEventListener('change', () => { boxes().forEach((b) => { b.checked = all.checked; }); refresh(); });
                boxes().forEach((b) => b.addEventListener('change', refresh));

                bulk?.querySelector('[name="status"]')?.addEventListener('change', (e) => {
                    bulk.querySelectorAll('[data-bulk-need]').forEach((s) => s.classList.toggle('hidden', s.dataset.bulkNeed !== e.target.value));
                });
                bulk?.addEventListener('submit', (e) => {
                    if (e.submitter?.hasAttribute('data-list-delete') && !confirm(`Delete ${picked().length} selected record(s)? This cannot be undone.`)) {
                        e.preventDefault();
                        return;
                    }
                    bulk.querySelectorAll('input[name="ids[]"]').forEach((i) => i.remove());
                    picked().forEach((b) => bulk.insertAdjacentHTML('beforeend', `<input type="hidden" name="ids[]" value="${Number(b.value)}">`));
                });

                const form = document.getElementById('list-status-form');
                const send = (url, fields) => {
                    form.action = url;
                    Object.entries(fields).forEach(([name, value]) => {
                        const input = document.createElement('input');
                        input.type = 'hidden'; input.name = name; input.value = value;
                        form.append(input);
                    });
                    form.submit();
                };
                document.querySelectorAll('[data-list-status]').forEach((select) => {
                    const needs = [...select.parentElement.querySelectorAll('[data-list-need]')];
                    const before = select.value;
                    select.addEventListener('change', () => {
                        const need = needs.find((s) => s.dataset.listNeed === select.value);
                        needs.forEach((s) => s.classList.toggle('hidden', s !== need));
                        if (need) return;
                        if (['cancelled', 'left'].includes(select.value) && !confirm(`Mark this record "${select.selectedOptions[0].text}"?`)) {
                            select.value = before;
                            return;
                        }
                        send(select.dataset.listStatus, { status: select.value });
                    });
                    needs.forEach((s) => s.addEventListener('change', () => {
                        if (s.value) send(select.dataset.listStatus, { status: select.value, [s.dataset.field]: s.value });
                    }));
                });
                refresh();
            })();
        </script>
    @endpush
@endonce
