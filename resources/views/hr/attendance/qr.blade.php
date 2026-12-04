@extends('layouts.app')

@section('title', 'QR Attendance')
@section('breadcrumb', 'HR / Attendance / QR Code')

@section('content')
    @php
        $url = $qr->scanUrl();
        $host = parse_url($url, PHP_URL_HOST);
        $localOnly = in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
    @endphp
    <div class="max-w-6xl space-y-6">
        @if ($localOnly)
            <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 print:hidden">
                <strong>This QR points to {{ $host }}, which phones can't open.</strong>
                Open this page from the address employees' phones use (your server's IP on the office Wi-Fi, or your website), then download / print the QR.
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-[auto_1fr]">
            {{-- The poster: what gets printed / downloaded. --}}
            <div class="card mx-auto w-full max-w-sm p-6 text-center print:max-w-none print:border-0 print:shadow-none" id="qr-poster">
                <div class="text-lg font-extrabold text-navy-900">{{ config('company.name') }}</div>
                <div class="text-sm font-semibold text-slate-600">कर्मचारी हाजिरी – QR स्कैन करें</div>
                <div class="mx-auto my-4 w-64 print:w-96" data-qr data-url="{{ $url }}"></div>
                <div class="text-sm text-slate-700">आते और जाते समय फ़ोन से स्कैन करें</div>
                <div class="text-xs text-slate-500">Scan with your phone when you arrive and when you leave</div>
                <div class="mt-2 text-[10px] text-slate-400">{{ $qr->label }} · {{ $qr->created_at->format('d M Y') }}</div>
            </div>

            <div class="space-y-6 print:hidden">
                <div class="card">
                    <div class="card-header">
                        <div>
                            <h2 class="card-title">Gate QR code</h2>
                            <p class="text-xs text-slate-500">Print it and put it up at the gate. Employees sign in once on their phone, then just scan it with the camera.</p>
                        </div>
                    </div>
                    <div class="space-y-4 p-5 text-sm">
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="btn btn-primary" data-qr-download><x-icon name="download" class="h-4 w-4" /> Download PNG</button>
                            <button type="button" class="btn btn-secondary" onclick="window.print()"><x-icon name="printer" class="h-4 w-4" /> Print</button>
                            @module('hr_attendance', 'edit')
                                <form method="POST" action="{{ route('hr.attendance.qr.regenerate') }}" data-confirm="Make a new QR code? The printed one stops working immediately and must be replaced.">
                                    @csrf
                                    <button class="btn btn-secondary text-red-600"><x-icon name="refresh" class="h-4 w-4" /> New QR code</button>
                                </form>
                            @endmodule
                        </div>
                        <dl class="grid gap-3 sm:grid-cols-2">
                            <x-detail label="Employee sign-in page"><span class="font-mono text-xs break-all">{{ route('staff.login') }}</span></x-detail>
                            <x-detail label="Employees who can sign in">{{ $withPin }} with a PIN</x-detail>
                        </dl>
                        <p class="text-xs text-slate-500">
                            Rules: first scan of the day = in-time, next scan (at least {{ \App\Support\QrAttendance::MIN_GAP_MINUTES }} min later) = out-time.
                            Late arrival is noted against the shift's grace time, overtime is worked out at out-time.
                            A day HR has already marked as leave / holiday / weekly off / absent isn't changed by a scan.
                            If the printed QR is copied or lost, make a new one.
                        </p>
                    </div>
                </div>

                @if ($withoutPin->isNotEmpty())
                    <div class="card">
                        <div class="card-header">
                            <div>
                                <h2 class="card-title">No PIN yet ({{ $withoutPin->count() }})</h2>
                                <p class="text-xs text-slate-500">These active employees can't sign in. Set a 4-digit PIN (and a mobile number) on their record.</p>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2 p-5">
                            @foreach ($withoutPin as $e)
                                @module('hr_employees', 'edit')
                                    <a href="{{ route('hr.employees.edit', $e) }}" class="badge bg-slate-100 text-slate-700 hover:bg-slate-200">{{ $e->name }} ({{ $e->code }})</a>
                                @else
                                    <span class="badge bg-slate-100 text-slate-700">{{ $e->name }} ({{ $e->code }})</span>
                                @endmodule
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <div class="card print:hidden">
            <div class="card-header flex-wrap">
                <div>
                    <h2 class="card-title">Scans on {{ $date->format('d M Y') }}</h2>
                    <p class="text-xs text-slate-500">Every scan, with what the employee was shown when attendance wasn't marked.</p>
                </div>
                <form method="GET" class="flex gap-2">
                    <input type="date" name="date" value="{{ $date->format('Y-m-d') }}" class="form-input w-auto" aria-label="Date">
                    <button class="btn btn-secondary">Show</button>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="table-classic">
                    <thead><tr><th>Time</th><th>Employee</th><th>Result</th><th>Shown to employee</th></tr></thead>
                    <tbody>
                    @forelse ($scans as $scan)
                        <tr>
                            <td class="whitespace-nowrap tabular-nums">{{ $scan->scanned_at->format('h:i:s A') }}</td>
                            <td class="whitespace-nowrap">{{ $scan->employee?->name }} <span class="text-xs text-slate-500">{{ $scan->employee?->code }}</span></td>
                            <td><span class="badge {{ $scan->resultTone() }}">{{ $scan->resultLabel() }}</span></td>
                            <td class="text-sm text-slate-600">{{ $scan->message }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-sm text-slate-500">No scans on this day.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js"></script>
<script>
    (() => {
        const box = document.querySelector('[data-qr]');
        if (typeof qrcode === 'undefined') {
            box.innerHTML = '<p class="text-sm text-red-600">The QR code couldn\'t be drawn: this page needs internet access to load the QR library.</p>';
            return;
        }
        const qr = qrcode(0, 'M');
        qr.addData(box.dataset.url);
        qr.make();
        box.innerHTML = qr.createSvgTag({ cellSize: 8, margin: 2, scalable: true });

        // PNG poster: company name, the code and the instructions, ready to print at any size.
        document.querySelector('[data-qr-download]').addEventListener('click', () => {
            const n = qr.getModuleCount(), cell = 20, margin = 4 * cell, size = n * cell + margin * 2;
            const W = size + 160, H = size + 420;
            const c = document.createElement('canvas');
            c.width = W; c.height = H;
            const g = c.getContext('2d');
            g.fillStyle = '#fff'; g.fillRect(0, 0, W, H);
            g.fillStyle = '#0f2a4a'; g.textAlign = 'center';
            g.font = 'bold 56px sans-serif'; g.fillText(@json(config('company.name')), W / 2, 100);
            g.font = 'bold 40px sans-serif'; g.fillText('कर्मचारी हाजिरी – QR स्कैन करें', W / 2, 165);
            const x0 = (W - size) / 2, y0 = 210;
            g.fillStyle = '#000';
            for (let r = 0; r < n; r++) for (let col = 0; col < n; col++) if (qr.isDark(r, col)) g.fillRect(x0 + margin + col * cell, y0 + margin + r * cell, cell, cell);
            g.fillStyle = '#334155'; g.font = '34px sans-serif';
            g.fillText('आते और जाते समय फ़ोन से स्कैन करें', W / 2, y0 + size + 70);
            g.font = '28px sans-serif'; g.fillText('Scan with your phone when you arrive and when you leave', W / 2, y0 + size + 120);
            const a = document.createElement('a');
            a.download = 'attendance-qr.png';
            a.href = c.toDataURL('image/png');
            a.click();
        });
    })();
</script>
@endpush
