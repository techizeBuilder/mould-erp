<?php

namespace App\Http\Controllers;

use App\Support\ListActions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** The row status dropdown and the bulk status / delete bar shared by the list pages. */
class ListActionController extends Controller
{
    public function status(Request $request, string $list, int $id)
    {
        $definition = ListActions::get($list);
        abort_unless($definition['apply'] && ListActions::allows($definition, 'edit'), 403);

        $data = $this->validateStatus($request, $definition);
        $record = $definition['model']::findOrFail($id);
        $error = $this->apply($definition, $record, $data);

        return $error ? back()->with('error', $error) : back()->with('success', 'Status updated.');
    }

    public function bulk(Request $request, string $list)
    {
        $definition = ListActions::get($list);

        $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['status', 'delete'])],
        ], ['ids.required' => 'Tick at least one row.']);

        $delete = $request->input('action') === 'delete';
        abort_unless($definition[$delete ? 'delete' : 'apply'] && ListActions::allows($definition, $delete ? 'delete' : 'edit'), 403);

        $data = $delete ? [] : $this->validateStatus($request, $definition);
        $done = 0;
        $errors = [];

        foreach ($definition['model']::whereKey($request->input('ids'))->get() as $record) {
            $error = $delete ? $this->delete($definition, $record) : $this->apply($definition, $record, $data);
            $error ? $errors[] = $error : $done++;
        }

        $response = back();

        if ($done) {
            $response->with('success', $done.' '.str('record')->plural($done).($delete ? ' deleted.' : ' updated.'));
        }
        if ($errors) {
            $errors = collect($errors)->unique();
            $response->with('error', $errors->take(5)->join(' ').($errors->count() > 5 ? ' …and '.($errors->count() - 5).' more.' : ''));
        }

        return $response;
    }

    private function validateStatus(Request $request, array $definition): array
    {
        $rules = ['status' => ['required', Rule::in(array_keys($definition['options'](null)))]];

        foreach ($definition['needs'] as $status => [$field, $choices]) {
            $rules[$field] = ['exclude_unless:status,'.$status, 'required', Rule::in(array_keys($choices))];
        }

        return $request->validate($rules, ['lost_reason.required' => 'Pick why it was lost.', 'status.required' => 'Choose a status.']);
    }

    private function apply(array $definition, Model $record, array $data): ?string
    {
        if ($definition['current']($record) === $data['status']) {
            return null;
        }

        return $definition['apply']($record, $data['status'], $data['lost_reason'] ?? null);
    }

    /** Runs the module's own destroy() and picks up the reason if it refused. */
    private function delete(array $definition, Model $record): ?string
    {
        [$controller, $parameter] = $definition['delete'];
        session()->forget(['success', 'error']);

        try {
            app()->call([app($controller), 'destroy'], [$parameter => $record]);
        } catch (HttpException $e) {
            return $e->getMessage() ?: 'One record could not be deleted.';
        }

        $error = session()->pull('error');
        session()->forget('success');

        return $error;
    }
}
