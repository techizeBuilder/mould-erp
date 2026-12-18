@props(['list'])
@php $d = \App\Support\ListActions::get($list); @endphp
@if (($d['apply'] && \App\Support\ListActions::allows($d, 'edit')) || ($d['delete'] && \App\Support\ListActions::allows($d, 'delete')))
    <th class="w-10"><input type="checkbox" data-list-all class="h-4 w-4 accent-brand-600" aria-label="Select all"></th>
@endif
