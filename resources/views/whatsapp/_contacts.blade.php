{{-- The chat list. $contacts, $contact (open one or null). --}}
@forelse ($contacts as $c)
    <a href="{{ route('whatsapp.index', array_filter(['c' => $c->id, 'q' => request('q'), 'filter' => request('filter')])) }}"
       class="flex items-center gap-3 border-b border-slate-100 px-3 py-2.5 hover:bg-slate-50 {{ $contact?->id === $c->id ? 'bg-emerald-50' : '' }}">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-emerald-500 to-teal-600 text-sm font-bold text-white">{{ $c->initials() }}</span>
        <span class="min-w-0 flex-1">
            <span class="flex items-baseline justify-between gap-2">
                <span class="truncate text-sm font-semibold text-slate-800">{{ $c->displayName() }}</span>
                <span class="shrink-0 text-[11px] {{ $c->unread_count ? 'font-bold text-emerald-600' : 'text-slate-400' }}">{{ $c->last_message_at ? ($c->last_message_at->isToday() ? $c->last_message_at->format('h:i A') : $c->last_message_at->format('d M')) : '' }}</span>
            </span>
            <span class="flex items-center justify-between gap-2">
                <span class="truncate text-xs text-slate-500">{{ $c->last_preview ?: $c->prettyNumber() }}</span>
                @if ($c->unread_count)<span class="shrink-0 rounded-full bg-emerald-500 px-1.5 text-[11px] font-bold text-white">{{ $c->unread_count }}</span>@endif
            </span>
        </span>
    </a>
@empty
    <div class="px-4 py-10 text-center text-sm text-slate-500">{{ request('q') || request('filter') ? 'No chats match.' : 'No chats yet. Messages sent to your WhatsApp number appear here.' }}</div>
@endforelse
