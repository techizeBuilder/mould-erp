{{-- Status dropdown of one row. The slot is what people without the right (or records that can't change) see. --}}
@props(['list', 'record'])
@php
    $d = \App\Support\ListActions::get($list);
    $current = $d['current']($record);
    $options = $d['apply'] && \App\Support\ListActions::allows($d, 'edit') ? $d['options']($record) : [];
    $all = defined($d['model'].'::STATUSES') ? $d['model']::STATUSES : ['active' => 'Active', 'inactive' => 'Inactive'];
    $label = is_array($all[$current] ?? null) ? $all[$current]['label'] : ($all[$current] ?? ucfirst($current));
@endphp
@if (array_diff_key($options, [$current => 1]))
    <div class="flex flex-col gap-1">
        <select class="form-input w-auto min-w-32 py-1 text-sm" aria-label="Status" data-list-status="{{ route('list-actions.status', [$list, $record->getKey()]) }}">
            @if (! isset($options[$current]))
                <option value="{{ $current }}" selected disabled>{{ $label }}</option>
            @endif
            @foreach ($options as $value => $text)
                <option value="{{ $value }}" @selected($current === $value)>{{ $text }}</option>
            @endforeach
        </select>
        @foreach ($d['needs'] as $status => [$field, $choices])
            <select class="form-input hidden w-auto py-1 text-sm" data-list-need="{{ $status }}" data-field="{{ $field }}" aria-label="Reason">
                <option value="">— Why? —</option>
                @foreach ($choices as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
            </select>
        @endforeach
    </div>
@else
    {{ $slot }}
@endif
