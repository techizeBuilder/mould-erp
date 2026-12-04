@extends('staff.layout')

@section('title', 'मेरी हाजिरी')

@use('App\Support\QrAttendance')

@section('content')
    @php $fmt = fn ($t) => $t ? \Illuminate\Support\Carbon::createFromTimeString($t)->format('h:i A') : '—'; @endphp

    <div class="card p-5">
        <div class="text-sm text-slate-500">नमस्ते,</div>
        <div class="text-xl font-bold text-navy-900">{{ $employee->name }}</div>
        <div class="text-xs text-slate-500">{{ $employee->code }}@if ($employee->designation) · {{ $employee->designation }}@endif</div>
    </div>

    <div class="card p-5">
        <div class="mb-3 flex items-center justify-between">
            <h2 class="font-bold text-navy-900">आज – {{ today()->format('d-m-Y') }}</h2>
            @if ($today)
                <span class="badge {{ \App\Models\Attendance::tone($today->status) }}">{{ QrAttendance::STATUS_HINDI[$today->status] ?? $today->status }}</span>
            @else
                <span class="badge bg-slate-100 text-slate-600">अभी हाजिरी नहीं लगी</span>
            @endif
        </div>
        <div class="grid grid-cols-2 gap-3 text-center">
            <div class="rounded-lg bg-slate-50 p-3"><div class="text-xs text-slate-500">आगमन</div><div class="text-lg font-bold">{{ $fmt($today?->in_time) }}</div></div>
            <div class="rounded-lg bg-slate-50 p-3"><div class="text-xs text-slate-500">प्रस्थान</div><div class="text-lg font-bold">{{ $fmt($today?->out_time) }}</div></div>
        </div>
    </div>

    <div class="rounded-xl border-2 border-dashed border-brand-300 bg-brand-50 p-5 text-center">
        <div class="text-3xl">📷</div>
        <div class="mt-2 font-bold text-navy-900">हाजिरी कैसे लगाएँ</div>
        <ol class="mt-2 space-y-1 text-left text-sm text-slate-700">
            <li>1. फ़ोन का कैमरा (या Google Lens / QR स्कैनर) खोलें।</li>
            <li>2. गेट पर लगे QR कोड को स्कैन करें और खुलने वाला लिंक खोलें।</li>
            <li>3. आते समय स्कैन = आगमन, जाते समय स्कैन = प्रस्थान।</li>
        </ol>
    </div>

    @if ($lastScan && ! in_array($lastScan->result, ['in', 'out'], true))
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <div class="font-semibold">पिछला स्कैन ({{ $lastScan->scanned_at->format('d-m-Y h:i A') }}) – हाजिरी नहीं लगी:</div>
            <div>{{ $lastScan->message }}</div>
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h2 class="card-title">पिछले 14 दिन</h2></div>
        @forelse ($recent as $a)
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-2.5 text-sm last:border-0">
                <span>{{ $a->date->format('d-m-Y') }}</span>
                <span class="text-xs text-slate-500">{{ $fmt($a->in_time) }} – {{ $fmt($a->out_time) }}</span>
                <span class="badge {{ \App\Models\Attendance::tone($a->status) }}">{{ QrAttendance::STATUS_HINDI[$a->status] ?? $a->status }}</span>
            </div>
        @empty
            <p class="px-5 py-4 text-sm text-slate-500">अभी कोई हाजिरी दर्ज नहीं है।</p>
        @endforelse
    </div>
@endsection
