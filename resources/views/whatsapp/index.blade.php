@extends('layouts.app')

@section('title', 'WhatsApp Chat')
@section('breadcrumb', 'WhatsApp Chat')

@php
    $windowOpen = $contact?->windowOpen();
    $day = null;
@endphp

@section('content')
    @if (! $configured)
        <div class="mb-4 flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <x-icon name="alert" class="mt-0.5 h-4 w-4 shrink-0" />
            <div>WhatsApp isn't connected yet, so messages can't be sent or received.
                @superadmin <a href="{{ route('admin.settings.index', ['section' => 'whatsapp']) }}" class="font-semibold underline">Set it up in Settings</a>. @else Ask the Super Admin to set it up in Settings. @endsuperadmin
            </div>
        </div>
    @endif

    <div class="card grid overflow-hidden lg:grid-cols-[22rem_1fr]" style="height: calc(100vh - 11rem); min-height: 32rem;">
        {{-- Chat list --}}
        <div class="flex min-h-0 flex-col border-r border-slate-200 {{ $contact ? 'hidden lg:flex' : 'flex' }}">
            <div class="space-y-2 border-b border-slate-200 bg-slate-50 p-3">
                <form method="GET" class="flex gap-2" id="chat-search">
                    <input name="q" value="{{ request('q') }}" class="form-input py-1.5 text-sm" placeholder="Search name or number">
                    @if ($contact)<input type="hidden" name="c" value="{{ $contact->id }}">@endif
                    <select name="filter" class="form-input w-auto py-1.5 text-sm" onchange="this.form.submit()" aria-label="Show">
                        <option value="">All</option>
                        <option value="unread" @selected(request('filter') === 'unread')>Unread</option>
                    </select>
                </form>
                @module('whatsapp_chat', 'create')
                    <details class="group" @if ($errors->has('phone')) open @endif>
                        <summary class="flex cursor-pointer list-none items-center gap-1.5 text-sm font-semibold text-emerald-700 hover:text-emerald-800"><x-icon name="plus" class="h-4 w-4" /> New chat</summary>
                        <form method="POST" action="{{ route('whatsapp.start') }}" class="mt-2 space-y-2">
                            @csrf
                            <input name="phone" value="{{ old('phone') }}" required class="form-input py-1.5 text-sm" placeholder="Mobile number, e.g. 98765 43210">
                            <input name="name" value="{{ old('name') }}" class="form-input py-1.5 text-sm" placeholder="Name (optional)">
                            @error('phone') <p class="form-error">{{ $message }}</p> @enderror
                            <button class="btn btn-primary w-full py-1.5 text-sm">Open chat</button>
                        </form>
                    </details>
                @endmodule
            </div>
            <div class="min-h-0 flex-1 overflow-y-auto" id="contact-list">
                @include('whatsapp._contacts')
            </div>
        </div>

        {{-- Conversation --}}
        <div class="flex min-h-0 flex-col {{ $contact ? 'flex' : 'hidden lg:flex' }}">
            @if ($contact)
                <div class="flex items-center gap-3 border-b border-slate-200 bg-slate-50 px-4 py-2.5">
                    <a href="{{ route('whatsapp.index') }}" class="text-slate-500 lg:hidden" aria-label="Back to chats"><x-icon name="chevron-left" /></a>
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-emerald-500 to-teal-600 text-sm font-bold text-white">{{ $contact->initials() }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-semibold text-slate-800">{{ $contact->displayName() }}</div>
                        <div class="flex flex-wrap gap-x-3 text-xs text-slate-500">
                            <span>{{ $contact->prettyNumber() }}</span>
                            @if ($contact->profile_name && $contact->profile_name !== $contact->displayName())<span>~{{ $contact->profile_name }}</span>@endif
                            @if ($contact->customer)
                                <a href="{{ route('orders.customers.show', $contact->customer) }}" class="font-semibold text-brand-600 hover:underline">Customer {{ $contact->customer->code }}</a>
                            @elseif ($contact->lead)
                                <a href="{{ route('sales.leads.show', $contact->lead) }}" class="font-semibold text-brand-600 hover:underline">Lead {{ $contact->lead->code }}</a>
                            @endif
                        </div>
                    </div>
                    @module('whatsapp_chat', 'edit')
                        <details class="relative">
                            <summary class="cursor-pointer list-none rounded p-1.5 text-slate-500 hover:bg-slate-200" title="Rename"><x-icon name="pencil" class="h-4 w-4" /></summary>
                            <form method="POST" action="{{ route('whatsapp.rename', $contact) }}" class="absolute right-0 z-10 mt-1 flex w-72 gap-2 rounded-lg border border-slate-200 bg-white p-2 shadow-lg">
                                @csrf @method('PATCH')
                                <input name="name" value="{{ $contact->name }}" maxlength="150" class="form-input py-1.5 text-sm" placeholder="Name to show">
                                <button class="btn btn-primary py-1.5 text-sm">Save</button>
                            </form>
                        </details>
                    @endmodule
                </div>

                <div class="min-h-0 flex-1 space-y-1.5 overflow-y-auto bg-[#efeae2] px-4 py-3" id="thread">
                    @if ($hasOlder)
                        <div class="text-center"><a href="{{ route('whatsapp.index', ['c' => $contact->id, 'before' => $messages->first()->id]) }}" class="inline-block rounded-full bg-white/80 px-3 py-1 text-xs font-semibold text-slate-600 shadow-sm hover:bg-white">Older messages</a></div>
                    @endif
                    @forelse ($messages as $m)
                        @php $d = ($m->message_at ?? $m->created_at)->toDateString(); @endphp
                        @if ($d !== $day)
                            @php $day = $d; $date = $m->message_at ?? $m->created_at; @endphp
                            <div class="py-1 text-center" data-day-label="{{ $d }}"><span class="rounded-md bg-white/80 px-2.5 py-0.5 text-[11px] font-semibold text-slate-500 shadow-sm">{{ $date->isToday() ? 'Today' : ($date->isYesterday() ? 'Yesterday' : $date->format('d M Y')) }}</span></div>
                        @endif
                        @include('whatsapp._message')
                    @empty
                        <div class="py-16 text-center text-sm text-slate-500" id="thread-empty">No messages yet. {{ $windowOpen ? '' : 'Start the conversation with a template below.' }}</div>
                    @endforelse
                </div>

                @module('whatsapp_chat', 'create')
                    <div class="border-t border-slate-200 bg-slate-50 px-3 py-2.5">
                        <div class="{{ $windowOpen ? 'hidden' : '' }} mb-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900" id="window-closed">
                            @if ($contact->last_incoming_at)
                                Their last message was over 24 hours ago, so WhatsApp only lets you send an approved template until they reply.
                            @else
                                They haven't messaged you yet, so WhatsApp only lets you start with an approved template.
                            @endif
                        </div>

                        <form method="POST" action="{{ route('whatsapp.send', $contact) }}" enctype="multipart/form-data" id="composer" class="{{ $windowOpen ? '' : 'hidden' }}">
                            @csrf
                            <div class="mb-1.5 hidden items-center gap-2 rounded-lg bg-white px-3 py-1.5 text-sm shadow-sm" id="file-chip">
                                <x-icon name="paper-clip" class="h-4 w-4 text-slate-500" /><span class="min-w-0 flex-1 truncate" id="file-name"></span>
                                <button type="button" class="text-slate-400 hover:text-red-600" id="file-clear" aria-label="Remove file">×</button>
                            </div>
                            <div class="flex items-end gap-2">
                                <label class="cursor-pointer rounded-full p-2 text-slate-500 hover:bg-slate-200" title="Attach a photo, video, audio or document (up to 16 MB)">
                                    <x-icon name="paper-clip" />
                                    <input type="file" name="file" class="hidden" id="file-input" accept=".jpg,.jpeg,.png,.mp4,.3gp,.mp3,.ogg,.aac,.amr,.m4a,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv">
                                </label>
                                <textarea name="body" rows="1" maxlength="4096" class="form-input max-h-40 min-h-[2.5rem] flex-1 resize-none rounded-2xl py-2" placeholder="Type a message — Enter to send, Shift+Enter for a new line" id="body"></textarea>
                                <button class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-emerald-600 text-white hover:bg-emerald-700 disabled:opacity-50" id="send-btn" aria-label="Send"><x-icon name="send" class="h-5 w-5" /></button>
                            </div>
                            <p class="mt-1 hidden text-xs text-red-600" id="send-error"></p>
                        </form>

                        <details class="mt-1.5" id="template-box" @if (! $windowOpen) open @endif>
                            <summary class="cursor-pointer text-xs font-semibold text-emerald-700 hover:text-emerald-800">Send template</summary>
                            @if ($templateError)
                                <p class="mt-1.5 text-xs text-red-600">Couldn't load templates: {{ $templateError }}</p>
                            @elseif (! $templates)
                                <p class="mt-1.5 text-xs text-slate-500">No approved templates found. Create them in Meta Business Manager → WhatsApp Manager → Message templates, and make sure the WhatsApp Business Account ID is filled in Settings.</p>
                            @else
                                <form method="POST" action="{{ route('whatsapp.template', $contact) }}" class="mt-1.5 space-y-2" id="template-form">
                                    @csrf
                                    <select name="template" class="form-input py-1.5 text-sm" id="template-pick" required>
                                        <option value="">Choose a template…</option>
                                        @foreach ($templates as $t)
                                            <option value="{{ $t['name'] }}|{{ $t['language'] }}" data-body="{{ $t['body'] }}" data-header="{{ $t['header'] }}" data-params="{{ $t['params'] }}">{{ $t['name'] }} ({{ $t['language'] }}){{ $t['category'] ? ' · '.strtolower($t['category']) : '' }}</option>
                                        @endforeach
                                    </select>
                                    <div class="hidden rounded-lg bg-white px-3 py-2 text-sm whitespace-pre-wrap text-slate-700 shadow-sm" id="template-preview"></div>
                                    <div class="grid gap-2 sm:grid-cols-2" id="template-params"></div>
                                    <button class="btn bg-emerald-600 py-1.5 text-sm text-white hover:bg-emerald-700">Send template</button>
                                </form>
                            @endif
                        </details>
                    </div>
                @endmodule
            @else
                <div class="flex flex-1 flex-col items-center justify-center gap-2 bg-slate-50 text-center text-slate-500">
                    <x-icon name="chat" class="h-12 w-12 text-emerald-500" />
                    <div class="font-semibold text-slate-700">WhatsApp Chat</div>
                    <p class="max-w-sm text-sm">Pick a chat on the left, or start a new one with a mobile number.</p>
                </div>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
<script>
(() => {
    const pollUrl = @json(route('whatsapp.poll'));
    const contactId = @json($contact?->id);
    const params = new URLSearchParams(location.search);
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const thread = document.getElementById('thread');
    const list = document.getElementById('contact-list');
    let lastId = {{ (int) ($messages->last()?->id ?? 0) }};
    const TICKS = {sending: '🕓', sent: '✓', delivered: '✓✓', read: '✓✓', failed: '⚠ Not sent'};

    const nearBottom = () => !thread || thread.scrollHeight - thread.scrollTop - thread.clientHeight < 120;
    const toBottom = () => { if (thread) thread.scrollTop = thread.scrollHeight; };
    toBottom();
    thread?.querySelectorAll('img').forEach(img => img.addEventListener('load', () => { if (nearBottom()) toBottom(); }, {once: true}));

    const append = html => {
        if (!thread || !html) return;
        document.getElementById('thread-empty')?.remove();
        const stick = nearBottom();
        const box = document.createElement('div');
        box.innerHTML = html;
        [...box.children].forEach(el => { if (!thread.querySelector(`[data-msg="${el.dataset.msg}"]`)) thread.appendChild(el); });
        if (stick) toBottom();
    };

    const setTick = (id, s) => {
        const el = document.querySelector(`[data-tick="${id}"]`);
        if (!el || el.dataset.status === s.status) return;
        el.dataset.status = s.status;
        el.textContent = TICKS[s.status] || '';
        el.title = s.error || s.status;
        el.className = 'font-bold ' + (s.status === 'read' ? 'text-sky-500' : s.status === 'failed' ? 'text-red-600' : 'text-slate-400');
    };

    const setWindow = w => {
        if (!w) return;
        document.getElementById('composer')?.classList.toggle('hidden', !w.open);
        document.getElementById('window-closed')?.classList.toggle('hidden', w.open);
    };

    // Ask for news every few seconds (less often when the tab is hidden).
    let busy = false;
    const poll = async () => {
        if (busy) return;
        busy = true;
        try {
            const q = new URLSearchParams({after: lastId});
            if (contactId) q.set('c', contactId);
            ['q', 'filter'].forEach(k => params.get(k) && q.set(k, params.get(k)));
            const r = await fetch(pollUrl + '?' + q, {headers: {Accept: 'application/json'}});
            if (r.ok) {
                const d = await r.json();
                append(d.html);
                lastId = Math.max(lastId, d.lastId || 0);
                Object.entries(d.statuses || {}).forEach(([id, s]) => setTick(id, s));
                setWindow(d.window);
                const top = list.scrollTop;
                list.innerHTML = d.contacts;
                list.scrollTop = top;
                document.title = (d.unread ? `(${d.unread}) ` : '') + document.title.replace(/^\(\d+\) /, '');
            }
        } catch (e) { /* try again next time */ }
        busy = false;
    };
    const loop = () => setTimeout(async () => { await poll(); loop(); }, document.hidden ? 15000 : 4000);
    loop();

    // ---- Composer ----
    const form = document.getElementById('composer');
    if (form) {
        const body = document.getElementById('body');
        const file = document.getElementById('file-input');
        const chip = document.getElementById('file-chip');
        const err = document.getElementById('send-error');
        const btn = document.getElementById('send-btn');
        const grow = () => { body.style.height = 'auto'; body.style.height = Math.min(body.scrollHeight, 160) + 'px'; };
        body.addEventListener('input', grow);
        body.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit(); } });
        file.addEventListener('change', () => {
            chip.classList.toggle('hidden', !file.files.length);
            chip.classList.toggle('flex', !!file.files.length);
            document.getElementById('file-name').textContent = file.files[0]?.name || '';
            body.placeholder = file.files.length ? 'Add a caption (optional)' : 'Type a message — Enter to send, Shift+Enter for a new line';
        });
        document.getElementById('file-clear').addEventListener('click', () => { file.value = ''; file.dispatchEvent(new Event('change')); });

        form.addEventListener('submit', async e => {
            e.preventDefault();
            if (!body.value.trim() && !file.files.length) return;
            btn.disabled = true;
            err.classList.add('hidden');
            try {
                const r = await fetch(form.action, {method: 'POST', body: new FormData(form), headers: {Accept: 'application/json', 'X-CSRF-TOKEN': token}});
                const d = await r.json().catch(() => ({}));
                if (d.html) { append(d.html); lastId = Math.max(lastId, d.id || 0); toBottom(); }
                if (d.error || d.message) { err.textContent = d.error || Object.values(d.errors || {}).flat()[0] || d.message; err.classList.remove('hidden'); }
                if (r.ok && d.html && !d.error) { body.value = ''; file.value = ''; file.dispatchEvent(new Event('change')); grow(); }
            } catch (x) {
                err.textContent = 'Could not reach the server. Check the connection and try again.';
                err.classList.remove('hidden');
            }
            btn.disabled = false;
            body.focus();
        });
    }

    // ---- Templates ----
    const pick = document.getElementById('template-pick');
    if (pick) {
        const esc = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
        const box = document.getElementById('template-params');
        const preview = document.getElementById('template-preview');
        const draw = () => {
            const o = pick.selectedOptions[0];
            const n = Number(o?.dataset.params || 0);
            const values = [...box.querySelectorAll('input')].map(i => i.value);
            box.innerHTML = Array.from({length: n}, (_, i) => `<input name="params[]" required class="form-input py-1.5 text-sm" placeholder="{{ '{{' }}${i + 1}}}" value="${esc(values[i] || '')}">`).join('');
            box.querySelectorAll('input').forEach(i => i.addEventListener('input', show));
            show();
        };
        const show = () => {
            const o = pick.selectedOptions[0];
            if (!o || !o.value) { preview.classList.add('hidden'); return; }
            const vals = [...box.querySelectorAll('input')].map(i => i.value);
            const text = (o.dataset.header ? o.dataset.header + '\n' : '') + o.dataset.body.replace(/\{\{\s*(\d+)\s*\}\}/g, (m, k) => vals[k - 1] || m);
            preview.textContent = text;
            preview.classList.remove('hidden');
        };
        pick.addEventListener('change', draw);
        const tform = document.getElementById('template-form');
        tform.addEventListener('submit', async e => {
            e.preventDefault();
            const b = tform.querySelector('button');
            b.disabled = true;
            const r = await fetch(tform.action, {method: 'POST', body: new FormData(tform), headers: {Accept: 'application/json', 'X-CSRF-TOKEN': token}});
            const d = await r.json().catch(() => ({}));
            if (d.html) { append(d.html); lastId = Math.max(lastId, d.id || 0); toBottom(); pick.value = ''; draw(); }
            if (d.error || (!r.ok && d.message)) alert(d.error || d.message);
            b.disabled = false;
        });
    }
})();
</script>
@endpush
