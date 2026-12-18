@props(['list', 'id'])
@php $d = \App\Support\ListActions::get($list); @endphp
@if (($d['apply'] && \App\Support\ListActions::allows($d, 'edit')) || ($d['delete'] && \App\Support\ListActions::allows($d, 'delete')))
    <td><input type="checkbox" value="{{ $id }}" data-list-check class="h-4 w-4 accent-brand-600" aria-label="Select row"></td>
@endif
