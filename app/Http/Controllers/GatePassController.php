<?php

namespace App\Http\Controllers;

use App\Models\Dispatch;
use App\Support\Pos;
use DomainException;
use Illuminate\Http\Request;

/**
 * The gate's side of a dispatch: find a gate pass (by scanning its QR code, or by pass or vehicle number), check the
 * vehicle and goods against it, and let them out. A pass works once; a cancelled one never.
 */
class GatePassController extends Controller
{
    public function index(Request $request)
    {
        $term = trim((string) $request->query('q'));

        // A pass number or a vehicle with exactly one pass waiting: open it straight away.
        if ($term !== '') {
            $matches = Dispatch::where('code', strtoupper($term))
                ->orWhere(fn ($q) => $q->where('vehicle_number', Dispatch::plate($term))->where('status', 'ready'))
                ->get();
            if ($matches->count() === 1) {
                return redirect()->route('gate-pass.show', $matches->first());
            }
        }

        $base = Dispatch::with(['customer:id,company_name', 'voucher:id,code']);

        return view('gate-pass.index', [
            'term' => $term,
            'matches' => $term !== '' ? (clone $base)->where(fn ($q) => $q->where('code', 'like', "%$term%")
                ->orWhere('vehicle_number', 'like', '%'.Dispatch::plate($term).'%'))->latest('id')->take(20)->get() : null,
            'waiting' => (clone $base)->waiting()->oldest('id')->get(),
            'exited' => (clone $base)->with('exitedBy:id,name')->where('status', 'exited')->where('exited_at', '>=', today())->latest('exited_at')->get(),
        ]);
    }

    public function show(Dispatch $dispatch)
    {
        return view('gate-pass.show', ['pass' => $this->loaded($dispatch), 'due' => $this->due($dispatch)]);
    }

    /** The printable pass: for whoever made the bill (POS) or works the gate. */
    public function print(Request $request, Dispatch $dispatch)
    {
        $user = $request->user();
        abort_unless($user->canModule('pos', 'view') || $user->canModule('gate_pass', 'show'), 403);

        return view('gate-pass.print', ['pass' => $this->loaded($dispatch)]);
    }

    public function exit(Request $request, Dispatch $dispatch)
    {
        $data = $request->validate(['exit_note' => ['nullable', 'string', 'max:300']]);

        try {
            Pos::exitGate($dispatch, $request->user(), $data['exit_note'] ?? null);
        } catch (DomainException $e) {
            return redirect()->route('gate-pass.show', $dispatch)->with('error', $e->getMessage());
        }

        return redirect()->route('gate-pass.index')->with('success', "Gate pass {$dispatch->code}: exit recorded at {$dispatch->exited_at->format('h:i A')}"
            .($dispatch->vehicle_number ? " for vehicle {$dispatch->plateDisplay()}" : '').'.');
    }

    protected function loaded(Dispatch $dispatch): Dispatch
    {
        return $dispatch->load(['voucher.items.product', 'customer', 'salesOrder:id,code,po_number', 'creator:id,name', 'exitedBy:id,name']);
    }

    /** What is still owed on the bill, so the gate can see it (it does not stop the exit). */
    protected function due(Dispatch $dispatch): float
    {
        return $dispatch->voucher_id ? (float) Pos::dues()->get($dispatch->voucher_id, 0.0) : 0.0;
    }
}
