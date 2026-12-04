@extends('layouts.app')

@section('title', 'Upload Bill')
@section('breadcrumb', 'Upload Bill')

@use('App\Models\BillUpload')
@use('App\Support\Money')

{{-- The gateman's only screen: built for a phone, camera first. --}}
@section('content')
    <div class="mx-auto max-w-lg space-y-6">
        <form method="POST" action="{{ route('bill-upload.store') }}" enctype="multipart/form-data" class="card" data-upload-form>
            @csrf
            <div class="card-header">
                <div>
                    <h2 class="card-title">Upload a bill</h2>
                    <p class="text-xs text-slate-500">Take a clear photo of the whole bill and press Submit. The details are read from the photo and sent to accounts automatically.</p>
                </div>
            </div>
            <div class="space-y-5 p-5">
                <div>
                    <span class="form-label">Bill photo <span class="text-red-600">*</span></span>
                    {{-- capture="environment" opens the phone's back camera directly, with no gallery or files to pick from. --}}
                    <input id="photo" name="photo" type="file" accept="image/*" capture="environment" required class="sr-only" data-photo>
                    <label for="photo" class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed border-brand-300 bg-brand-50 px-4 py-8 text-center hover:bg-brand-100" data-camera>
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="h-10 w-10 text-brand-600" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" />
                        </svg>
                        <span class="font-semibold text-brand-700" data-camera-text>Open camera</span>
                        <span class="text-xs text-slate-500">Hold the phone over the whole bill</span>
                    </label>
                    <img alt="Bill photo preview" class="mt-3 hidden max-h-72 w-full rounded border border-slate-200 object-contain" data-preview>
                    @error('photo') <p class="form-error">{{ $message }}</p> @enderror
                </div>

                <button class="btn btn-primary w-full justify-center" data-submit>Submit bill</button>
            </div>
        </form>

        @if ($recent->isNotEmpty())
            <div class="card">
                <div class="card-header"><h2 class="card-title">My recent uploads</h2></div>
                @foreach ($recent as $upload)
                    <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 text-sm last:border-0">
                        <div>
                            <div class="font-semibold text-slate-800">{{ $upload->party_name ?? 'Bill #'.$upload->id }}</div>
                            <div class="text-xs text-slate-500">{{ $upload->uploaded_at->format('d M Y, h:i A') }}@if ($upload->amount) · ₹{{ Money::format($upload->amount) }}@endif</div>
                            @if ($ai = $upload->aiBadge())<span class="badge mt-1 {{ $ai[1] }}">{{ $ai[0] }}</span>@endif
                        </div>
                        <a href="{{ route('bill-upload.photo', $upload) }}" target="_blank" class="text-xs font-semibold text-brand-600 hover:underline">Photo</a>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
    (() => {
        const form = document.querySelector('[data-upload-form]');
        const input = form.querySelector('[data-photo]'), preview = form.querySelector('[data-preview]');
        input.addEventListener('change', () => {
            const file = input.files[0];
            const ok = file && file.type.startsWith('image/');
            if (ok) preview.src = URL.createObjectURL(file);
            preview.classList.toggle('hidden', !ok);
            form.querySelector('[data-camera-text]').textContent = ok ? 'Retake photo' : 'Open camera';
        });
        // One tap, one upload: stop a double submit on a slow connection.
        form.addEventListener('submit', (e) => {
            // The file input is hidden, so the browser can't point at it: say so plainly.
            if (!input.files.length) {
                e.preventDefault();
                alert('Take a photo of the bill first.');
                return;
            }
            const btn = form.querySelector('[data-submit]');
            btn.disabled = true;
            btn.textContent = 'Sending…';
        });
    })();
</script>
@endpush
