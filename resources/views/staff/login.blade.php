@extends('staff.layout')

@section('title', 'लॉग इन')

@section('content')
    @if ($fromScan)
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            हाजिरी लगाने के लिए पहले लॉग इन करें। लॉग इन के बाद आपकी हाजिरी अपने-आप दर्ज हो जाएगी।
        </div>
    @endif

    <form method="POST" action="{{ route('staff.login.attempt') }}" class="card space-y-5 p-5">
        @csrf
        <div>
            <h1 class="text-xl font-bold text-navy-900">लॉग इन करें</h1>
            <p class="text-sm text-slate-500">अपना मोबाइल नंबर और 4 अंकों का PIN डालें।</p>
        </div>
        <div>
            <label for="phone" class="form-label">मोबाइल नंबर</label>
            <input id="phone" name="phone" type="tel" inputmode="numeric" autocomplete="tel" maxlength="15" required autofocus
                   value="{{ old('phone') }}" class="form-input text-lg tracking-wider" placeholder="98765 43210">
            @error('phone') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="pin" class="form-label">PIN (4 अंक)</label>
            <input id="pin" name="pin" type="password" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="current-password" required
                   class="form-input text-center font-mono text-2xl tracking-[0.6em]" placeholder="••••">
            @error('pin') <p class="form-error">{{ $message }}</p> @enderror
        </div>
        <button class="btn btn-primary w-full justify-center py-3 text-base">लॉग इन</button>
        <p class="text-center text-xs text-slate-500">PIN नहीं है या भूल गए? HR से संपर्क करें।</p>
        {{-- Testing help, never shown on the live site. --}}
        @if (app()->isLocal())
            <p class="rounded-lg border border-dashed border-amber-300 bg-amber-50 px-3 py-2 text-center text-sm text-amber-900">
                Local test: मोबाइल <strong>8758058916</strong> · PIN <strong>1234</strong>
            </p>
        @endif
    </form>
@endsection
