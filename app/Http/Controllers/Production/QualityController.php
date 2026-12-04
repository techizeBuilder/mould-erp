<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductionEntry;
use App\Models\QualityCheck;
use App\Support\Production;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Quality Check: produced pieces waiting to be checked, and approved / rejected pieces for each type of product.
 */
class QualityController extends Controller
{
    public function index(Request $request)
    {
        $type = $request->query('type');
        $type = array_key_exists((string) $type, Product::TYPES) ? $type : null;
        $from = $this->date($request->query('from'), today()->startOfMonth());
        $to = $this->date($request->query('to'), today());
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        $range = fn ($q) => $q->whereBetween('checked_on', [$from->toDateString(), $to->toDateString()]);

        return view('quality.index', [
            'type' => $type,
            'from' => $from,
            'to' => $to,
            'pending' => ProductionEntry::with(['machine', 'shift', 'product', 'job.salesOrder:id,code'])->where('qc_status', 'pending')
                ->when($type, fn ($q) => $q->where('product_type', $type))->orderBy('produced_on')->orderBy('id')->get(),
            'pendingByType' => ProductionEntry::where('qc_status', 'pending')->selectRaw('product_type, sum(quantity) as n')->groupBy('product_type')->pluck('n', 'product_type'),
            // Each type of product kept separate.
            'totals' => QualityCheck::where($range)->selectRaw('product_type, sum(approved_qty) as approved, sum(rejected_qty) as rejected, sum(semi_rejected_qty) as semi')
                ->groupBy('product_type')->get()->keyBy('product_type'),
            'byProduct' => QualityCheck::where($range)->when($type, fn ($q) => $q->where('product_type', $type))->with('product:id,code,name')
                ->selectRaw('product_id, product_type, sum(approved_qty) as approved, sum(rejected_qty) as rejected, sum(semi_rejected_qty) as semi')
                ->groupBy('product_id', 'product_type')->orderBy('product_type')->get(),
            'recent' => QualityCheck::where($range)->when($type, fn ($q) => $q->where('product_type', $type))
                ->with(['product:id,code,name', 'entry.machine:id,code', 'checker:id,name'])->latest('id')->limit(30)->get(),
            'toPack' => (int) QualityCheck::waitingForPacking()->selectRaw('coalesce(sum(approved_qty - packed_qty), 0) as n')->value('n'),
        ]);
    }

    public function store(Request $request, ProductionEntry $entry)
    {
        $data = $request->validate([
            'approved_qty' => ['required', 'integer', 'min:0'],
            'semi_rejected_qty' => ['nullable', 'integer', 'min:0'],
            'rejected_qty' => ['required', 'integer', 'min:0'],
            'reject_reason' => ['nullable', 'string', 'max:255'],
        ], [], ['approved_qty' => 'approved', 'semi_rejected_qty' => 'semi-rejected', 'rejected_qty' => 'rejected']);
        $semi = (int) ($data['semi_rejected_qty'] ?? 0);

        if (($data['rejected_qty'] > 0 || $semi > 0) && blank($data['reject_reason'] ?? null)) {
            return back()->with('error', 'Say why pieces of '.$entry->product->name.' were '.($data['rejected_qty'] > 0 ? 'rejected' : 'semi-rejected').'.');
        }

        try {
            Production::check($entry, $data['approved_qty'], $data['rejected_qty'], $data['reject_reason'] ?? null, $request->user(), null, $semi);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$entry->product->name}: ".number_format($data['approved_qty']).' approved (waiting for packing)'
            .($semi ? ', '.number_format($semi).' semi-rejected (added to reusable stock)' : '').', '.number_format($data['rejected_qty']).' rejected.');
    }

    protected function date(?string $value, Carbon $default): Carbon
    {
        try {
            return $value ? Carbon::parse($value)->startOfDay() : $default;
        } catch (\Throwable) {
            return $default;
        }
    }
}
