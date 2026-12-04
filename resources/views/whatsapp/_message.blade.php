{{-- One chat bubble. $m: WaMessage. --}}
@php
    $in = $m->isIncoming();
    $text = $m->body !== null && $m->body !== '' ? e($m->body) : '';
    if ($text !== '') {
        // WhatsApp formatting (*bold*, _italic_, ~strike~) and clickable links.
        $text = preg_replace('/(?<![\w*])\*(?!\s)([^*\n]+?)(?<!\s)\*(?![\w*])/u', '<strong>$1</strong>', $text);
        $text = preg_replace('/(?<![\w_])_(?!\s)([^_\n]+?)(?<!\s)_(?![\w_])/u', '<em>$1</em>', $text);
        $text = preg_replace('/(?<![\w~])~(?!\s)([^~\n]+?)(?<!\s)~(?![\w~])/u', '<del>$1</del>', $text);
        $text = preg_replace('#\bhttps?://[^\s<]+#i', '<a href="$0" target="_blank" rel="noopener noreferrer" class="underline break-all">$0</a>', $text);
    }
    $media = $m->hasMedia() ? route('whatsapp.media', $m) : null;
@endphp
<div class="flex {{ $in ? 'justify-start' : 'justify-end' }}" data-msg="{{ $m->id }}" data-day="{{ ($m->message_at ?? $m->created_at)->toDateString() }}">
    <div class="max-w-[78%] rounded-xl px-3 py-2 text-sm shadow-sm {{ $in ? 'rounded-tl-sm bg-white text-slate-800' : 'rounded-tr-sm bg-emerald-100 text-slate-800' }} {{ $m->status === 'failed' ? 'ring-1 ring-red-300' : '' }}">
        @if ($m->type === 'template')
            <div class="mb-1 text-[11px] font-semibold tracking-wide text-emerald-700 uppercase">Template · {{ $m->template_name }}</div>
        @endif

        @if ($media)
            @switch($m->type)
                @case('image') @case('sticker')
                    <a href="{{ $media }}" target="_blank" class="mb-1 block"><img src="{{ $media }}" alt="Photo" loading="lazy" class="{{ $m->type === 'sticker' ? 'h-32 w-32' : 'max-h-72 max-w-full' }} rounded-lg bg-slate-100 object-contain"></a>
                    @break
                @case('video')
                    <video src="{{ $media }}" controls preload="none" class="mb-1 max-h-72 max-w-full rounded-lg bg-black"></video>
                    @break
                @case('audio')
                    <audio src="{{ $media }}" controls preload="none" class="mb-1 w-64 max-w-full"></audio>
                    @break
                @default
                    <a href="{{ $media }}?download=1" class="mb-1 flex items-center gap-2 rounded-lg bg-black/5 px-3 py-2 hover:bg-black/10">
                        <x-icon name="document" class="h-6 w-6 shrink-0 text-slate-500" />
                        <span class="min-w-0"><span class="block truncate font-semibold">{{ $m->file_name ?: 'Document' }}</span><span class="text-xs text-slate-500">Download</span></span>
                    </a>
            @endswitch
        @endif

        @if ($text !== '')<div class="break-words whitespace-pre-wrap">{!! $text !!}</div>@endif

        <div class="mt-0.5 flex items-center justify-end gap-1 text-[11px] text-slate-500">
            @if (! $in && $m->sender)<span class="mr-1 truncate">{{ $m->sender->name }} ·</span>@endif
            <span title="{{ ($m->message_at ?? $m->created_at)->format('d M Y, h:i A') }}">{{ ($m->message_at ?? $m->created_at)->format('h:i A') }}</span>
            @unless ($in)
                <span data-tick="{{ $m->id }}" data-status="{{ $m->status }}" title="{{ $m->error ?: ucfirst($m->status) }}" class="font-bold {{ $m->status === 'read' ? 'text-sky-500' : ($m->status === 'failed' ? 'text-red-600' : 'text-slate-400') }}">{{ ['sending' => '🕓', 'sent' => '✓', 'delivered' => '✓✓', 'read' => '✓✓', 'failed' => '⚠ Not sent'][$m->status] ?? '' }}</span>
            @endunless
        </div>
        @if ($m->status === 'failed' && $m->error)<div class="mt-1 text-xs text-red-600" data-error="{{ $m->id }}">{{ $m->error }}</div>@endif
    </div>
</div>
