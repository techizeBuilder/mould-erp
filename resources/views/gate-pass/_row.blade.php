<a href="{{ route('gate-pass.show', $p) }}" class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 last:border-0 hover:bg-slate-50">
    <div class="min-w-0">
        <div class="flex items-center gap-2">
            <span class="font-mono text-sm font-bold text-navy-800">{{ $p->code }}</span>
            <span class="badge {{ $p->statusTone() }}">{{ $p->statusLabel() }}</span>
        </div>
        <div class="truncate text-sm font-semibold text-slate-700">{{ $p->customer?->company_name ?? '—' }}</div>
        <div class="text-xs text-slate-500">
            {{ $p->modeLabel() }}@if ($p->packages) · {{ $p->packages }} {{ \Illuminate\Support\Str::plural('package', $p->packages) }}@endif
            · {{ $p->status === 'exited' ? 'left '.$p->exited_at->format('h:i A') : 'made '.$p->created_at->format('d M, h:i A') }}
        </div>
    </div>
    @if ($p->vehicle_number)
        <span class="shrink-0 rounded-md border-2 border-slate-800 bg-yellow-50 px-2 py-0.5 font-mono text-base font-extrabold tracking-wide text-slate-900">{{ $p->plateDisplay() }}</span>
    @endif
</a>
