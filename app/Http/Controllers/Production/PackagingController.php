<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Models\Packing;
use App\Models\Product;
use App\Models\QualityCheck;
use App\Models\StockItem;
use App\Support\Packaging;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Packaging: QC-approved pieces waiting to be packed, packing them (packing material from Inventory, place of storage),
 * and what was packed where.
 */
class PackagingController extends Controller
{
    public function index(Request $request)
    {
        $from = $this->date($request->query('from'), today()->subDays(29));
        $to = $this->date($request->query('to'), today());
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        // Approved pieces still to pack, by product, and within each product by order (0 = made for stock).
        $lots = QualityCheck::waitingForPacking()
            ->with(['product:id,code,name,product_type,pieces_per_pack,image_path', 'entry:id,produced_on,machine_id,production_job_id', 'entry.machine:id,code', 'entry.job:id,sales_order_id', 'entry.job.salesOrder:id,code,customer_id', 'entry.job.salesOrder.customer:id,company_name'])
            ->orderBy('checked_on')->orderBy('id')->get();
        $waiting = $lots->groupBy('product_id')->map(function ($g) {
            $p = $g->first()->product;

            return [
                'product' => $p,
                'qty' => $g->sum(fn ($qc) => $qc->toPack()),
                'since' => $g->min('checked_on'),
                'orders' => $g->groupBy(fn ($qc) => (int) ($qc->entry?->job?->sales_order_id ?? 0))->map(fn ($o, $id) => [
                    'id' => $id ?: 'stock',
                    'label' => $id ? $o->first()->entry->job->salesOrder->code.' · '.($o->first()->entry->job->salesOrder->customer?->company_name ?? '') : 'For stock',
                    'qty' => $o->sum(fn ($qc) => $qc->toPack()),
                ])->values(),
                'lots' => $g,
            ];
        })->sortBy(fn ($w) => $w['product']?->name)->values();

        $packings = Packing::with(['product:id,code,name,image_path', 'salesOrder:id,code', 'materials.item:id,name,unit', 'creator:id,name'])
            ->whereBetween('packed_on', [$from->toDateString(), $to->toDateString()])
            ->when($request->filled('product'), fn ($q) => $q->where('product_id', $request->integer('product')))
            ->when($request->filled('place'), fn ($q) => $q->where('storage_place', 'like', '%'.$request->query('place').'%'))
            ->latest('packed_on')->latest('id')->paginate(30)->withQueryString();

        $byPlace = Packing::with('product:id,code,name')
            ->whereBetween('packed_on', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('storage_place, product_id, sum(quantity) as qty, sum(packs) as packs')
            ->groupBy('storage_place', 'product_id')->orderBy('storage_place')->get()->groupBy('storage_place');

        return view('packaging.index', [
            'waiting' => $waiting,
            'packings' => $packings,
            'byPlace' => $byPlace,
            'from' => $from,
            'to' => $to,
            'materials' => StockItem::whereIn('kind', Packaging::MATERIAL_KINDS)->where('status', 'active')
                ->orderByRaw("CASE kind WHEN 'packing' THEN 0 ELSE 1 END")->orderBy('name')->get(['id', 'name', 'kind', 'unit', 'quantity']),
            'places' => Packaging::places(),
            'products' => Product::whereIn('id', Packing::select('product_id'))->orderBy('name')->get(['id', 'name']),
            'pick' => $request->integer('product') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'order' => ['nullable', 'string', 'max:20'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000000'],
            'pieces_per_pack' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'packs' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'storage_place' => ['required', 'string', 'max:150'],
            'packed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'materials' => ['nullable', 'array', 'max:20'],
            'materials.*.item' => ['nullable', 'integer'],
            'materials.*.qty' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ], [
            'product_id.required' => 'Pick the product being packed.',
            'storage_place.required' => 'Say where the packed goods are stored.',
            'materials.*.qty.*' => 'Packing material quantity must be a number, 0 or more.',
        ], ['quantity' => 'pieces packed', 'packs' => 'number of packs']);

        $order = $data['order'] ?? '';
        $data['sales_order_id'] = $order === '' ? null : ($order === 'stock' ? 0 : (int) $order);

        try {
            $packing = Packaging::pack($data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('packaging.index')->with('success', $packing->code().': '.number_format($packing->quantity)." pcs of {$packing->product->name} packed and stored at {$packing->storage_place}. Added to finished stock; packing material taken out of Inventory.");
    }

    public function destroy(Request $request, Packing $packing)
    {
        try {
            Packaging::undo($packing, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', 'Could not undo '.$packing->code().': '.$e->getMessage());
        }

        return back()->with('success', $packing->code().' undone: the pieces wait for packing again and the packing material is back in stock.');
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
