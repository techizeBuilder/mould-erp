@extends('auth.layout')

@section('title', 'Forgot password')

@section('content')
    <p class="mt-1 text-sm text-slate-500">Enter your login email. We will send a 6-digit code to it.</p>
    <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-5">
        @csrf
        <div>
            <label for="email" class="form-label">Email address</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" class="form-input" placeholder="you@company.com">
        </div>
        <button class="btn btn-primary w-full justify-center py-2.5">Send code</button>
    </form>
@endsection
