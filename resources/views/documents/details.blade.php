@extends('layouts.app')

@section('title', $heading.' – printed details')
@section('breadcrumb', $heading.' / Printed details')

@section('content')
    <form method="POST" action="{{ $action }}" class="max-w-4xl space-y-6">
        @csrf @method('PUT')
        <p class="text-sm text-slate-500">These are only printed on the document. Items, rates and totals don't change here.</p>

        @include('documents._details')

        <div class="card">
            <div class="card-header"><h2 class="card-title">Line printed below each item</h2></div>
            <div class="space-y-3 p-5">
                @foreach ($items as $item)
                    <div class="grid items-center gap-2 sm:grid-cols-2">
                        <label for="note-{{ $item->id }}" class="text-sm font-semibold text-slate-800">{{ $item->description }}</label>
                        <input id="note-{{ $item->id }}" name="notes[{{ $item->id }}]" value="{{ old('notes.'.$item->id, $item->detail) }}" maxlength="500" class="form-input" placeholder="e.g. 67 PKT *45 PCS">
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ $back }}" class="btn btn-secondary">Cancel</a>
            <button class="btn btn-primary">Save and open print</button>
        </div>
    </form>
@endsection
