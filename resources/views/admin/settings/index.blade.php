@extends('layouts.app')

@section('title', 'Settings')
@section('breadcrumb', 'Administration / Settings')

@use('App\Support\Settings')

@php
    $current = $sections[$section];
    $status = [
        'email' => ['ok' => config('mail.default') !== 'log' && filled(config('mail.mailers.smtp.host')) && filled(config('mail.mailers.smtp.username')), 'on' => config('mail.default') === 'log' ? "Not sending (log only)" : 'Set up', 'off' => 'Not set up'],
        'whatsapp' => ['ok' => \App\Support\WhatsApp::enabled(), 'on' => 'On', 'off' => \App\Support\WhatsApp::configured() ? 'Off' : 'Not set up'],
        'google' => ['ok' => \App\Support\GooglePlaces::configured(), 'on' => 'Set up', 'off' => 'Not set up'],
        'openai' => ['ok' => \App\Support\OpenAi::enabled(), 'on' => 'On', 'off' => \App\Support\OpenAi::configured() ? 'Off' : 'Not set up'],
    ];
@endphp

@section('content')
    <div class="grid gap-6 lg:grid-cols-[15rem_1fr]">
        {{-- Sections --}}
        <nav class="card self-start p-2">
            @foreach ($sections as $key => $s)
                <a href="{{ route('admin.settings.index', ['section' => $key]) }}"
                   class="flex items-center gap-2.5 rounded-md px-3 py-2 text-sm font-semibold {{ $key === $section ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-800' }}">
                    <x-icon name="{{ $s['icon'] }}" class="h-4 w-4" />
                    <span class="flex-1">{{ $s['label'] }}</span>
                    @isset($status[$key])
                        <span class="h-2 w-2 rounded-full {{ $status[$key]['ok'] ? 'bg-emerald-500' : 'bg-slate-300' }}" title="{{ $status[$key]['ok'] ? $status[$key]['on'] : $status[$key]['off'] }}"></span>
                    @endisset
                </a>
            @endforeach
        </nav>

        <div class="space-y-6">
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title flex items-center gap-2"><x-icon name="{{ $current['icon'] }}" class="h-5 w-5" /> {{ $current['label'] }}</h2>
                    @isset($status[$section])
                        <span class="badge {{ $status[$section]['ok'] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ $status[$section]['ok'] ? $status[$section]['on'] : $status[$section]['off'] }}</span>
                    @endisset
                </div>

                <form method="POST" action="{{ route('admin.settings.update', $section) }}" enctype="multipart/form-data" class="space-y-5 p-5" autocomplete="off">
                    @csrf @method('PUT')
                    <p class="text-sm text-slate-600">{{ $current['intro'] }}</p>
                    @if ($section === 'whatsapp')
                        @php $hook = route('whatsapp.webhook'); @endphp
                        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                            <div class="font-semibold">To receive messages in WhatsApp Chat</div>
                            <ol class="mt-1 list-decimal space-y-0.5 pl-5">
                                <li>Fill in the verify token and app secret below and save.</li>
                                <li>In Meta for Developers → your app → WhatsApp → Configuration → Webhook → Edit, enter:
                                    <div class="mt-1 grid gap-1 sm:grid-cols-[8rem_1fr]">
                                        <span class="text-emerald-700">Callback URL</span><code class="rounded bg-white px-2 py-0.5 break-all select-all">{{ $hook }}</code>
                                        <span class="text-emerald-700">Verify token</span><code class="rounded bg-white px-2 py-0.5 select-all">{{ Settings::get('whatsapp_verify_token') ?: '(save one below first)' }}</code>
                                    </div>
                                </li>
                                <li>Under Webhook fields, subscribe to <strong>messages</strong>.</li>
                            </ol>
                            @if (! str_starts_with($hook, 'https://') || preg_match('#//(localhost|127\.|192\.168\.|10\.)#', $hook))
                                <p class="mt-2 font-semibold text-amber-800">This address ({{ parse_url($hook, PHP_URL_HOST) }}) can't be reached by Meta. The ERP must be on a public HTTPS address (your live server, or a tunnel such as ngrok while testing) for messages to arrive. Set APP_URL in .env to that address.</p>
                            @endif
                            @unless (filled(config('services.whatsapp.app_secret')))
                                <p class="mt-2 text-amber-800">Without the app secret, the webhook accepts calls without checking they come from Meta.</p>
                            @endunless
                        </div>
                    @endif

                    <div class="grid gap-5 sm:grid-cols-2">
                        @foreach ($current['fields'] as $key => $field)
                            @php
                                $name = "settings[$key]";
                                $id = "set-$key";
                                $value = old("settings.$key", Settings::get($key));
                                $wide = in_array($field['type'], ['textarea', 'image'], true);
                            @endphp
                            <div class="{{ $wide ? 'sm:col-span-2' : '' }}">
                                @switch($field['type'])
                                    @case('toggle')
                                        <input type="hidden" name="{{ $name }}" value="0">
                                        <label class="flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3">
                                            <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" @checked($value) class="h-5 w-5 accent-brand-600">
                                            <span class="text-sm font-semibold text-slate-700">{{ $field['label'] }}</span>
                                        </label>
                                        @break

                                    @case('image')
                                        @php $url = Settings::imageUrl($key); @endphp
                                        <span class="form-label">{{ $field['label'] }}</span>
                                        <div class="flex items-start gap-4" data-image-input>
                                            <div class="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50 p-1" data-image-preview>
                                                <img src="{{ $url ?? ($key === 'company_logo' ? asset('images/logo.png') : Settings::logoUrl()) }}" alt="" class="h-full w-full object-contain {{ $url ? '' : 'opacity-40' }}">
                                            </div>
                                            <div class="min-w-0 flex-1 space-y-2">
                                                <input type="file" id="{{ $id }}" name="{{ $name }}" accept="image/png,image/jpeg,image/webp"
                                                       class="block w-full text-sm text-slate-600 file:mr-3 file:rounded file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-brand-700 hover:file:bg-brand-100"
                                                       onchange="const f = this.files[0]; if (!f) return; const img = new Image(); img.className = 'h-full w-full object-contain'; img.src = URL.createObjectURL(f); this.closest('[data-image-input]').querySelector('[data-image-preview]').replaceChildren(img);">
                                                <p class="text-xs text-slate-500">{{ $url ? 'Uploaded.' : 'Not uploaded — the default is shown.' }} {{ $field['hint'] ?? '' }}</p>
                                                @if ($url)
                                                    <label class="flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" name="clear[]" value="{{ $key }}" class="h-4 w-4 accent-red-600"> Remove and use the default</label>
                                                @endif
                                            </div>
                                        </div>
                                        @break

                                    @case('password')
                                        @php $saved = filled(Settings::get($key)); @endphp
                                        <label for="{{ $id }}" class="form-label">{{ $field['label'] }}</label>
                                        <div class="relative">
                                            <input type="password" id="{{ $id }}" name="{{ $name }}" maxlength="{{ $field['max'] ?? 191 }}" class="form-input pr-16" autocomplete="new-password"
                                                   placeholder="{{ $saved ? '•••••••• saved — leave blank to keep' : ($field['placeholder'] ?? '') }}">
                                            <button type="button" class="absolute inset-y-0 right-0 px-3 text-xs font-semibold text-slate-500 hover:text-slate-700"
                                                    onclick="const i = this.previousElementSibling; i.type = i.type === 'password' ? 'text' : 'password'; this.textContent = i.type === 'password' ? 'Show' : 'Hide';">Show</button>
                                        </div>
                                        @if ($saved)
                                            <label class="mt-1.5 flex items-center gap-2 text-xs text-slate-500"><input type="checkbox" name="clear[]" value="{{ $key }}" class="h-3.5 w-3.5 accent-red-600"> Remove the saved {{ strtolower($field['label']) }}</label>
                                        @endif
                                        @break

                                    @case('select')
                                        <label for="{{ $id }}" class="form-label">{{ $field['label'] }}</label>
                                        <select id="{{ $id }}" name="{{ $name }}" class="form-input">
                                            @foreach ($field['options'] as $opt => $optLabel)
                                                <option value="{{ $opt }}" @selected((string) $value === (string) $opt)>{{ $optLabel }}</option>
                                            @endforeach
                                        </select>
                                        @break

                                    @case('textarea')
                                        <label for="{{ $id }}" class="form-label">{{ $field['label'] }}@if (! empty($field['required'])) <span class="text-red-600">*</span>@endif</label>
                                        <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ ($field['max'] ?? 0) > 1000 ? 5 : 3 }}" maxlength="{{ $field['max'] ?? 2000 }}" class="form-input" placeholder="{{ $field['placeholder'] ?? '' }}">{{ $value }}</textarea>
                                        @break

                                    @default
                                        <label for="{{ $id }}" class="form-label">{{ $field['label'] }}@if (! empty($field['required'])) <span class="text-red-600">*</span>@endif</label>
                                        <input type="{{ $field['type'] === 'number' ? 'number' : ($field['type'] === 'email' ? 'email' : ($field['type'] === 'url' ? 'url' : 'text')) }}"
                                               id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" @if (! empty($field['max'])) maxlength="{{ $field['max'] }}" @endif
                                               @if ($field['type'] === 'number') min="{{ $field['min'] ?? 1 }}" max="{{ $field['max_value'] ?? 65535 }}" @endif
                                               @if (! empty($field['required'])) required @endif
                                               class="form-input {{ ! empty($field['upper']) ? 'uppercase' : '' }}" placeholder="{{ $field['placeholder'] ?? '' }}">
                                @endswitch

                                @if (! empty($field['hint']) && $field['type'] !== 'image')
                                    <p class="mt-1 text-xs text-slate-500">{{ $field['hint'] }}</p>
                                @endif
                                @error("settings.$key") <p class="form-error">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>

                    <div class="flex items-center justify-between gap-3 border-t border-slate-100 pt-4">
                        <p class="text-xs text-slate-500">Saved in the database. A blank field uses the value from the <code>.env</code> file, if there is one.</p>
                        <button class="btn btn-primary"><x-icon name="check" class="h-4 w-4" /> Save {{ strtolower($current['label']) }}</button>
                    </div>
                </form>
            </div>

            {{-- Try the saved details --}}
            @if (in_array($section, ['email', 'whatsapp', 'google', 'openai'], true))
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Test the connection</h2></div>
                    <form method="POST" action="{{ route('admin.settings.test', $section) }}" class="flex flex-wrap items-end gap-3 p-5">
                        @csrf
                        @if ($section === 'email')
                            <div class="min-w-64 flex-1">
                                <label for="test-to" class="form-label">Send a test email to</label>
                                <input id="test-to" type="email" name="to" value="{{ old('to', auth()->user()->email) }}" required class="form-input">
                                @error('to') <p class="form-error">{{ $message }}</p> @enderror
                            </div>
                        @elseif ($section === 'whatsapp')
                            <div class="min-w-64 flex-1">
                                <label for="test-to" class="form-label">Send a test WhatsApp to</label>
                                <input id="test-to" name="to" value="{{ old('to') }}" required class="form-input" placeholder="Mobile number, e.g. 98XXXXXXXX">
                                <p class="mt-1 text-xs text-slate-500">Sends Meta's sample "hello_world" template. While your app is in development mode, the number must be on its list of test recipients.</p>
                                @error('to') <p class="form-error">{{ $message }}</p> @enderror
                            </div>
                        @elseif ($section === 'google')
                            <p class="flex-1 text-sm text-slate-600">Looks up one business ("plastic bottle manufacturer in Mumbai"). It doesn't count towards today's leads, but Google bills it as one search.</p>
                        @else
                            <p class="flex-1 text-sm text-slate-600">Asks the saved model for a one-line reply. This uses a few tokens on your OpenAI account.</p>
                        @endif
                        <button class="btn btn-secondary"><x-icon name="refresh" class="h-4 w-4" /> Run test</button>
                    </form>
                    <p class="px-5 pb-4 text-xs text-slate-500">The test uses the saved settings — save any changes first.</p>
                </div>
            @endif
        </div>
    </div>
@endsection
