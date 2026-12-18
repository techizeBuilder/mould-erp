{{--
    Type-to-search picker. Queries `url` (?q=…) for JSON [{id, title, meta, …}], and posts the chosen id as `name`
    (leave `name` empty to post nothing). Shows the current choice as a chip with a "Change" link.
    On a pick it fires a bubbling "picker:select" event whose detail is the whole JSON row, and on
    "Change" a "picker:clear" event. Pickers added later (e.g. a new line) start with window.initSearchPicker(el).
--}}
@props(['name' => null, 'url', 'value' => null, 'title' => null, 'meta' => null, 'label' => null, 'placeholder' => 'Type to search…', 'empty' => 'No matches found.', 'disabled' => false, 'inputId' => null, 'image' => false])
{{-- Thumbnails: rows with an "image" key get one (null = placeholder); `image` is the current choice's, false for none. --}}
@php $id = $inputId ?? 'picker-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($name ?: uniqid())); @endphp
<div {{ $attributes->class('relative') }} data-search-picker data-url="{{ $url }}" data-empty="{{ $empty }}">
    @if ($label)<label for="{{ $id }}" class="form-label">{!! $label !!}</label>@endif
    @if ($name)<input type="hidden" name="{{ $name }}" value="{{ $value }}" data-picker-value @disabled($disabled)>@endif

    <div class="{{ $value ? '' : 'hidden' }} flex items-center justify-between gap-3 rounded-lg border border-brand-200 bg-brand-50 px-3 py-2" data-picker-chip>
        <span class="{{ $image === false ? 'hidden' : 'flex' }} h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded border border-slate-200 bg-white text-[10px] text-slate-400" data-picker-thumb>
            @if ($image)<img src="{{ $image }}" alt="" class="h-full w-full object-contain">@else No image @endif
        </span>
        <div class="min-w-0 flex-1">
            <div class="truncate text-sm font-semibold text-slate-800" data-picker-title>{{ $title }}</div>
            <div class="truncate text-xs text-slate-500" data-picker-meta>{{ $meta }}</div>
        </div>
        <button type="button" class="shrink-0 text-xs font-semibold text-brand-600 hover:underline" data-picker-clear>Change</button>
    </div>

    <div class="{{ $value ? 'hidden' : '' }} relative" data-picker-search>
        <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
        <input id="{{ $id }}" type="search" autocomplete="off" class="form-input pl-9" placeholder="{{ $placeholder }}" data-picker-input>
    </div>
    <ul class="absolute inset-x-0 z-30 mt-1 hidden max-h-72 overflow-y-auto rounded-lg border border-slate-200 bg-white py-1 shadow-xl shadow-slate-900/10" data-picker-results></ul>
</div>

@once
    @push('scripts')
    <script>
        window.initSearchPicker = (box) => {
            if (box.dataset.pickerReady) return;
            box.dataset.pickerReady = '1';

            const q = (sel) => box.querySelector(sel);
            const input = q('[data-picker-input]'), list = q('[data-picker-results]'), hidden = q('[data-picker-value]');
            const chip = q('[data-picker-chip]'), search = q('[data-picker-search]');
            let timer, seq = 0, rows = [];

            const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const close = () => list.classList.add('hidden');
            const thumb = (url) => url ? `<img src="${esc(url)}" alt="" class="h-full w-full object-contain">` : 'No image';

            const load = async () => {
                const mine = ++seq;
                const url = new URL(box.dataset.url, location.origin);
                url.searchParams.set('q', input.value.trim());
                list.innerHTML = '<li class="px-3 py-2 text-sm text-slate-500">Searching…</li>';
                list.classList.remove('hidden');
                try {
                    const res = await fetch(url, { headers: { Accept: 'application/json' } });
                    const data = res.ok ? await res.json() : [];
                    if (mine !== seq) return;
                    rows = data;
                    list.innerHTML = rows.length
                        ? rows.map((r, i) => `<li><button type="button" class="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-brand-50" data-index="${i}">
                              ${'image' in r ? `<span class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded border border-slate-200 bg-white text-[10px] text-slate-400">${thumb(r.image)}</span>` : ''}
                              <span class="min-w-0 flex-1"><span class="flex items-center gap-2 text-sm font-semibold text-slate-800">${esc(r.title)}${r.badge ? `<span class="badge bg-slate-100 text-slate-600">${esc(r.badge)}</span>` : ''}</span>
                              <span class="block text-xs text-slate-500">${esc(r.meta)}</span></span></button></li>`).join('')
                        : `<li class="px-3 py-2 text-sm text-slate-500">${esc(box.dataset.empty)}</li>`;
                } catch (e) {
                    list.innerHTML = '<li class="px-3 py-2 text-sm text-red-600">Search failed. Please try again.</li>';
                }
            };

            input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 250); });
            input.addEventListener('focus', load);
            input.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); if (e.key === 'Escape') close(); });

            list.addEventListener('click', (e) => {
                const b = e.target.closest('button[data-index]');
                if (!b) return;
                const row = rows[+b.dataset.index];
                if (hidden) hidden.value = row.id ?? '';
                q('[data-picker-title]').textContent = row.title;
                q('[data-picker-meta]').textContent = row.meta ?? '';
                const picture = q('[data-picker-thumb]');
                picture.classList.toggle('hidden', !('image' in row));
                picture.classList.toggle('flex', 'image' in row);
                picture.innerHTML = thumb(row.image);
                chip.classList.remove('hidden');
                search.classList.add('hidden');
                close();
                hidden?.dispatchEvent(new Event('change', { bubbles: true }));
                box.dispatchEvent(new CustomEvent('picker:select', { bubbles: true, detail: row }));
            });

            q('[data-picker-clear]').addEventListener('click', () => {
                if (hidden) hidden.value = '';
                chip.classList.add('hidden');
                search.classList.remove('hidden');
                input.value = '';
                input.focus();
                hidden?.dispatchEvent(new Event('change', { bubbles: true }));
                box.dispatchEvent(new CustomEvent('picker:clear', { bubbles: true }));
            });

            document.addEventListener('click', (e) => { if (!box.contains(e.target)) close(); });
        };

        document.querySelectorAll('[data-search-picker]').forEach((box) => window.initSearchPicker(box));
    </script>
    @endpush
@endonce
