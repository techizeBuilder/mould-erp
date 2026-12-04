{{-- One figure: label, value, icon, gradient tone, optional hint and link. --}}
@php $tag = ! empty($href) ? 'a' : 'div'; @endphp
<{{ $tag }} @if (! empty($href)) href="{{ $href }}" @endif
    class="relative block overflow-hidden rounded-xl bg-gradient-to-br {{ $tone ?? 'from-brand-600 to-indigo-600' }} p-5 text-white shadow-lg transition {{ ! empty($href) ? 'hover:-translate-y-0.5 hover:shadow-xl' : '' }}">
    <div class="pointer-events-none absolute -top-8 -right-8 h-28 w-28 rounded-full bg-white/10"></div>
    <div class="pointer-events-none absolute -right-2 -bottom-10 h-24 w-24 rounded-full bg-white/10"></div>
    <div class="relative flex items-center justify-between gap-4">
        <div class="min-w-0">
            <div class="text-[13px] font-semibold text-white/85">{{ $label }}</div>
            <div class="mt-1 truncate font-display text-2xl font-extrabold tabular-nums xl:text-3xl">{{ $value }}</div>
            @if (! empty($hint))<div class="mt-1 text-xs font-medium text-white/80">{{ $hint }}</div>@endif
        </div>
        <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-white/20 ring-1 ring-white/30 backdrop-blur-sm"><x-icon :name="$icon" class="h-6 w-6" /></div>
    </div>
</{{ $tag }}>
