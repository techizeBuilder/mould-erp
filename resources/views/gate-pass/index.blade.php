@extends('layouts.app')

@section('title', 'Gate Pass')
@section('breadcrumb', 'Gate Pass')

{{-- The gate's screen, built for a phone: find a pass, see who is waiting to leave and who left today. --}}
@section('content')
    <div class="mx-auto max-w-2xl space-y-5">
        <form method="GET" action="{{ route('gate-pass.index') }}" class="card p-4">
            <label for="q" class="form-label">Gate pass no. or vehicle no.</label>
            <div class="flex gap-2">
                <input id="q" name="q" value="{{ $term }}" class="form-input font-mono text-lg uppercase" placeholder="GP-0001 or MH12AB1234" autocomplete="off" autofocus>
                <button class="btn btn-primary"><x-icon name="search" class="h-4 w-4" /> Find</button>
            </div>
            <p class="mt-2 text-xs text-slate-500">Or scan the QR code on the gate pass with the phone camera: it opens the pass here.</p>
            @module('bill_upload', 'create')
                <a href="{{ route('bill-upload.create') }}" class="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-brand-600 hover:underline"><x-icon name="download" class="h-4 w-4" /> Upload a bill photo instead</a>
            @endmodule
        </form>

        @if ($matches !== null)
            <div class="card card-slate">
                <div class="card-header"><h2 class="card-title">Found for "{{ $term }}"</h2></div>
                @forelse ($matches as $p) @include('gate-pass._row', ['p' => $p]) @empty
                    <p class="px-5 py-6 text-center text-sm font-semibold text-red-600">No gate pass matches. Do not let goods out without a valid gate pass.</p>
                @endforelse
            </div>
        @endif

        <div class="card card-amber">
            <div class="card-header">
                <h2 class="card-title">Waiting to exit</h2>
                <span class="badge bg-amber-100 text-amber-800">{{ $waiting->count() }}</span>
            </div>
            @forelse ($waiting as $p) @include('gate-pass._row', ['p' => $p]) @empty
                <p class="px-5 py-6 text-center text-sm text-slate-500">No vehicle is waiting with a gate pass.</p>
            @endforelse
        </div>

        <div class="card card-emerald">
            <div class="card-header">
                <h2 class="card-title">Left today</h2>
                <span class="badge bg-emerald-100 text-emerald-800">{{ $exited->count() }}</span>
            </div>
            @forelse ($exited as $p) @include('gate-pass._row', ['p' => $p]) @empty
                <p class="px-5 py-6 text-center text-sm text-slate-500">Nothing has left today yet.</p>
            @endforelse
        </div>
    </div>
@endsection
