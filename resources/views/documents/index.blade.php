@extends('layouts.app')

@php
    $label = $definition['label'];
    $plural = str($label)->plural();
    $base = 'documents.'.$definition['uri'];
    $module = $definition['module'];
@endphp

@section('title', $plural)
@section('breadcrumb', 'Bills & Documents / '.$plural)

@use('App\Support\Money')

@section('content')
    <div class="card">
        <div class="card-header flex-wrap">
            <div>
                <h2 class="card-title">{{ $plural }} <span class="ml-1 text-sm font-normal text-slate-500">({{ $documents->total() }})</span></h2>
                <p class="text-xs text-slate-500">{{ $definition['hint'] }}</p>
            </div>
            @module($module, 'create')
                <a href="{{ route("$base.create") }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> New {{ strtolower($label) }}</a>
            @endmodule
        </div>

        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-slate-200 bg-slate-50/60 px-5 py-3">
            <input name="search" value="{{ request('search') }}" class="form-input min-w-[180px] flex-1" placeholder="Search number or party" aria-label="Search">
            <input type="date" name="from" value="{{ request('from') }}" class="form-input w-auto" aria-label="From date">
            <input type="date" name="to" value="{{ request('to') }}" class="form-input w-auto" aria-label="To date">
            <button class="btn btn-secondary">Filter</button>
            @if (request()->hasAny(['search', 'from', 'to']))<a href="{{ route("$base.index") }}" class="text-sm font-semibold text-slate-500 hover:text-slate-700">Reset</a>@endif
        </form>

        <x-list.tools :list="$definition['uri']" />
        <div class="overflow-x-auto">
            <table class="table-classic">
                <thead><tr><x-list.check-all :list="$definition['uri']" /><th>Date</th><th>Number</th><th>Party</th><th class="text-right">Total (₹)</th><th class="text-right">Actions</th></tr></thead>
                <tbody>
                @forelse ($documents as $doc)
                    <tr>
                        <x-list.check :list="$definition['uri']" :id="$doc->id" />
                        <td class="whitespace-nowrap">{{ $doc->doc_date->format('d M Y') }}</td>
                        <td class="font-mono text-sm font-semibold whitespace-nowrap">{{ $doc->number }}</td>
                        <td>
                            <div class="font-semibold text-slate-800">{{ $doc->party['name'] }}</div>
                            @if ($doc->details['original_invoice'] ?? null)<div class="text-xs text-slate-500">Against {{ $doc->details['original_invoice'] }}</div>@endif
                        </td>
                        <td class="text-right font-semibold tabular-nums whitespace-nowrap">{{ Money::format($doc->total) }}</td>
                        <td>
                            <div class="flex justify-end gap-1.5">
                                @module($module, 'view')<a href="{{ $doc->routeTo('print') }}" class="btn btn-secondary btn-sm" title="Open / print" aria-label="Print {{ $doc->number }}"><x-icon name="printer" class="h-4 w-4" /></a>@endmodule
                                @module($module, 'edit')<a href="{{ $doc->routeTo('edit') }}" class="btn btn-secondary btn-sm" title="Edit" aria-label="Edit {{ $doc->number }}"><x-icon name="pencil" class="h-4 w-4" /></a>@endmodule
                                @module($module, 'delete')
                                    <form method="POST" action="{{ $doc->routeTo('destroy') }}" data-confirm="Delete {{ $label }} {{ $doc->number }}?{{ $doc->isNote() ? ' Account balances will change.' : '' }}">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-secondary btn-sm text-red-600" title="Delete" aria-label="Delete {{ $doc->number }}"><x-icon name="trash" class="h-4 w-4" /></button>
                                    </form>
                                @endmodule
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-12 text-center text-sm text-slate-500">No {{ strtolower($plural) }} yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($documents->hasPages())<div class="border-t border-slate-200 px-5 py-3">{{ $documents->links() }}</div>@endif
    </div>
@endsection
