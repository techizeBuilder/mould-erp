@extends('auth.layout')

@section('title', 'Set a new password')

@section('content')
    <p class="mt-1 text-sm text-slate-500">Enter the code sent to <strong>{{ $email }}</strong> and your new password.</p>

    {{-- Testing help: only on a local setup where mail is written to the log. --}}
    @if ($testCode)
        <p class="mt-4 rounded-lg border border-dashed border-amber-300 bg-amber-50 px-3 py-2 text-center text-sm text-amber-900">Local test code: <strong class="font-mono text-lg tracking-widest">{{ $testCode }}</strong></p>
    @endif

    <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-5">
        @csrf
        <div>
            <label for="code" class="form-label">6-digit code</label>
            <input id="code" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autofocus autocomplete="one-time-code" class="form-input text-center font-mono text-2xl tracking-[0.4em]">
        </div>
        <div>
            <label for="password" class="form-label">New password</label>
            <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password" class="form-input">
            <p class="mt-1 text-xs text-slate-500">At least 8 characters, with letters and numbers.</p>
        </div>
        <div>
            <label for="password_confirmation" class="form-label">Confirm new password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password" class="form-input">
        </div>
        <button class="btn btn-primary w-full justify-center py-2.5">Change password</button>
    </form>
    <a href="{{ route('password.request') }}" class="mt-4 block text-sm text-slate-500 hover:underline">Didn't get the code? Send again</a>
@endsection
