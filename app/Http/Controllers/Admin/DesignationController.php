<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Designation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DesignationController extends Controller
{
    public function index()
    {
        return view('admin.designations.index', [
            'designations' => Designation::withCount('users')->orderBy('name')->get(),
            'editing' => null,
        ]);
    }

    public function store(Request $request)
    {
        $designation = Designation::create($this->validated($request));

        return redirect()->route('admin.designations.index')->with('success', "Designation \"{$designation->name}\" created.");
    }

    public function edit(Designation $designation)
    {
        return view('admin.designations.index', [
            'designations' => Designation::withCount('users')->orderBy('name')->get(),
            'editing' => $designation,
        ]);
    }

    public function update(Request $request, Designation $designation)
    {
        $designation->update($this->validated($request, $designation));

        return redirect()->route('admin.designations.index')->with('success', "Designation \"{$designation->name}\" updated.");
    }

    /** The status dropdown on each row of the list. */
    public function updateStatus(Request $request, Designation $designation)
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Designation::STATUSES))]]);

        $designation->update($data);

        return back()->with('success', "Designation \"{$designation->name}\" is now {$designation->status}.");
    }

    /** Change the status of, or delete, every ticked designation. */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:designations,id'],
            'action' => ['required', Rule::in(['status', 'delete'])],
            'status' => ['exclude_unless:action,status', 'required', Rule::in(array_keys(Designation::STATUSES))],
        ], [
            'ids.required' => 'Tick at least one designation.',
            'status.required' => 'Choose the status to apply.',
        ]);

        $selected = Designation::whereKey($data['ids']);

        if ($data['action'] === 'status') {
            $count = $selected->update(['status' => $data['status']]);

            return back()->with('success', "{$count} ".str('designation')->plural($count)." set to {$data['status']}.");
        }

        // Assigned designations are kept, the same as when deleting one.
        $inUse = (clone $selected)->has('users')->orderBy('name')->pluck('name');
        $deleted = $selected->doesntHave('users')->delete();

        $response = redirect()->route('admin.designations.index');

        if ($deleted) {
            $response->with('success', "{$deleted} ".str('designation')->plural($deleted).' deleted.');
        }

        if ($inUse->isNotEmpty()) {
            $response->with('error', 'Not deleted because sub-admins are assigned: '.$inUse->join(', ').'.');
        }

        return $response;
    }

    public function destroy(Designation $designation)
    {
        if ($designation->users()->exists()) {
            return back()->with('error', "\"{$designation->name}\" is assigned to sub-admins. Re-assign them before deleting it.");
        }

        $designation->delete();

        return redirect()->route('admin.designations.index')->with('success', "Designation \"{$designation->name}\" deleted.");
    }

    protected function validated(Request $request, ?Designation $designation = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('designations')->ignore($designation?->id)],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
