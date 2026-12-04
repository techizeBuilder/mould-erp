<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Models\Machine;
use App\Models\Mould;
use App\Models\Product;
use App\Models\ProductionEntry;
use App\Models\ProductionJob;
use App\Models\ProductionSheetMould;
use App\Models\Shift;
use App\Models\StockItem;
use App\Support\Production;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Production: the day's production shift by shift, the queue of orders to make, and the machines on the floor.
 */
class ProductionController extends Controller
{
    /**
     * The production sheet for one date and one shift: the machines on that shift, each with the product it is making,
     * running / paused / maintenance hours and today's pieces. Each new day starts at 0.
     * Running orders are picked at the top; below the sheet: the day's production product-wise and machine-wise.
     */
    public function index(Request $request)
    {
        $date = $this->date($request->query('date'));
        $shifts = Shift::where('is_active', true)->orderBy('start_time')->get();
        $shift = $this->pickShift($shifts, $request->query('shift'), $date);
        $sk = $shift?->id ?? 0;

        $entries = ProductionEntry::with(['machine', 'shift', 'product', 'job.salesOrder:id,code', 'qualityCheck', 'materials.item:id,name,unit'])
            ->whereDate('produced_on', $date)->orderBy('shift_id')->orderBy('machine_id')->get();
        $shiftEntries = $entries->filter(fn ($e) => (int) $e->shift_id === (int) $sk);

        // This shift's machines, plus any that worked in it this day and were taken off since.
        $machineIds = Production::shiftMachineIds($shift?->id)->merge($shiftEntries->pluck('machine_id'))->unique()->values();
        $machines = Machine::whereIn('id', $machineIds)->orderBy('code')->get();

        $openJobs = ProductionJob::open()->withProgress()
            ->with(['product:id,code,name,material,weight_grams,product_type,image_path,mould_id','salesOrder:id,code,customer_id,required_by', 'salesOrder.customer:id,company_name'])
            ->orderBy('id')->get();
        $products = Product::where('status', 'active')->where('business_type', '!=', 'trading')->orderBy('name')->get(['id', 'code', 'name', 'material', 'weight_grams', 'product_type', 'image_path', 'mould_id']);

        // The product picker's options, each with its picture and the mould it is made in.
        $productOptions = $openJobs->where('running', true)->toBase()->map(fn ($j) => [
            'v' => 'job:'.$j->id, 'label' => $j->product->name, 'group' => 'Running orders',
            'sub' => ($j->salesOrder?->code ?? $j->code).' · '.number_format($j->remaining()).' left',
            'img' => $j->product->imageUrl(), 'mould' => $j->product->mould_id,
        ])->values()->merge($products->toBase()->map(fn ($p) => [
            'v' => 'product:'.$p->id, 'label' => $p->name, 'group' => 'For stock', 'sub' => $p->code,
            'img' => $p->imageUrl(), 'mould' => $p->mould_id,
        ]))->values();

        // Moulds that can be put on a machine, and those each machine used in this shift (or last time, for a new shift).
        $moulds = Mould::where('status', '!=', 'inactive')->orderBy('code')->get(['id', 'code', 'name', 'mould_type', 'cavities', 'image_path', 'status']);
        $fitted = DB::table('machine_mould')->get()->groupBy('machine_id')->map(fn ($g) => $g->pluck('mould_id')->map(fn ($id) => (int) $id)->all());

        // Raw materials that can be used, and the usual one for each product (from its material).
        $materials = StockItem::where('kind', '!=', 'finished')->where('status', 'active')->orderBy('kind')->orderBy('name')
            ->get(['id', 'name', 'kind', 'unit', 'material', 'quantity']);
        $rawByMaterial = $materials->where('kind', 'raw_material')->whereNotNull('material')->groupBy('material')->map(fn ($g) => $g->first()->id);
        $rawOf = $openJobs->where('running', true)->toBase()->mapWithKeys(fn ($j) => ['job:'.$j->id => $rawByMaterial[$j->product->material] ?? null])
            ->merge($products->toBase()->mapWithKeys(fn ($p) => ['product:'.$p->id => $rawByMaterial[$p->material] ?? null]))->filter();

        // Paused / maintenance hours from the machines' stoppages: this shift, and every shift for the day tables.
        $allMachineIds = $machineIds->merge($entries->pluck('machine_id'))->unique()->values();
        $downBy = ($shifts->isEmpty() ? collect([null]) : $shifts)
            ->mapWithKeys(fn ($s) => [$s?->id ?? 0 => Production::downtime($allMachineIds, $date, $s)]);
        [$windowFrom, $windowTo] = Production::shiftWindow($date, $shift);

        $sheetMoulds = ProductionSheetMould::with('mould:id,code,name')->whereDate('produced_on', $date)->get();
        $shiftMoulds = $sheetMoulds->filter(fn ($r) => (int) $r->shift_id === (int) $sk)->groupBy('machine_id')
            ->map(fn ($g) => $g->pluck('mould_id')->map(fn ($id) => (int) $id)->all());

        $from = $date->copy()->subDays(6);
        $week = ProductionEntry::whereBetween('produced_on', [$from->toDateString(), $date->toDateString()])
            ->selectRaw('produced_on, shift_id, sum(quantity) as qty, sum(electricity_kwh) as kwh, sum(raw_kg) as raw')
            ->groupBy('produced_on', 'shift_id')->get()
            ->groupBy(fn ($r) => Carbon::parse($r->produced_on)->toDateString());

        return view('production.index', [
            'date' => $date,
            'shifts' => $shifts,
            'shift' => $shift,
            'sk' => $sk,
            'shiftHours' => $shift ? round($shift->workMinutes() / 60, 2) : null,
            'entries' => $entries,
            'shiftEntries' => $shiftEntries,
            'cell' => $shiftEntries->groupBy('machine_id'),
            'productOptions' => $productOptions,
            'moulds' => $moulds,
            'fitted' => $fitted,
            'shiftMoulds' => $shiftMoulds,
            'lastMoulds' => Production::lastMoulds($machines->pluck('id')),
            'mouldsByMachine' => $sheetMoulds->groupBy('machine_id'),
            'machines' => $machines,
            'addable' => Machine::whereNotIn('id', $machineIds)->where('status', '!=', 'inactive')->orderBy('code')->get(),
            'orders' => $openJobs->filter(fn ($j) => $j->salesOrder)->groupBy('sales_order_id'),
            'jobs' => $openJobs->where('running', true)->values(),
            'products' => $products,
            'lastSource' => Production::lastSources($machines->pluck('id')),
            'productWise' => $entries->whereNotNull('product_id')->groupBy('product_id'),
            'machineWise' => $entries->groupBy('machine_id'),
            'week' => $week,
            'weekDates' => collect(range(0, 6))->map(fn ($i) => $date->copy()->subDays($i)),
            'pendingQc' => ProductionEntry::where('qc_status', 'pending')->sum('quantity'),
            'materials' => $materials,
            'rawOf' => $rawOf,
            'down' => $downBy[$sk] ?? [],
            'downBy' => $downBy,
            'windowFrom' => $windowFrom,
            'windowTo' => $windowTo,
            'liveShift' => now()->between($windowFrom, $windowTo),
        ]);
    }

    /**
     * Pause / maintenance / run button on a sheet row. The time is taken now; paused and maintenance hours are
     * worked out from these clicks. Answers JSON for the sheet's buttons.
     */
    public function machineState(Request $request, Machine $machine)
    {
        $data = $request->validate([
            'state' => ['required', Rule::in(array_keys(Machine::FLOOR_STATUSES))],
            'date' => ['nullable', 'date'],
            'shift' => ['nullable', 'integer'],
        ]);
        Production::setMachineState($machine, $data['state'], $request->user());
        $machine->refresh();

        if (! $request->expectsJson()) {
            return back()->with('success', "{$machine->code}: {$machine->floorStatusLabel()}.");
        }

        $date = $this->date($data['date'] ?? null);
        $shift = ($data['shift'] ?? null) ? Shift::find($data['shift']) : null;
        $d = Production::downtime(collect([$machine->id]), $date, $shift)[$machine->id] ?? ['paused' => 0, 'maintenance' => 0, 'open' => null, 'open_hours' => 0];

        return response()->json([
            'status' => $machine->status,
            'label' => $machine->floorStatusLabel(),
            'tone' => $machine->floorStatusTone(),
            'paused' => round($d['paused'] - ($d['open']?->kind === 'paused' ? $d['open_hours'] : 0), 4),
            'maintenance' => round($d['maintenance'] - ($d['open']?->kind === 'maintenance' ? $d['open_hours'] : 0), 4),
            'open_kind' => $d['open']?->kind,
            'open_start' => $d['open']?->started_at->getTimestampMs(),
        ]);
    }

    /** The shift asked for; otherwise the one running now (today), or the first. */
    protected function pickShift($shifts, $wanted, Carbon $date): ?Shift
    {
        if ($shifts->isEmpty()) {
            return null;
        }
        if ($wanted && ($s = $shifts->firstWhere('id', (int) $wanted))) {
            return $s;
        }
        if ($date->isToday()) {
            $now = now()->format('H:i:s');
            $current = $shifts->first(fn (Shift $s) => $s->isOvernight()
                ? ($now >= $s->start_time || $now < $s->end_time)
                : ($now >= $s->start_time && $now < $s->end_time));
            if ($current) {
                return $current;
            }
        }

        return $shifts->first();
    }

    /** The orders running on the floor (several can be picked). */
    public function running(Request $request)
    {
        $data = $request->validate(['order_ids' => ['nullable', 'array'], 'order_ids.*' => ['integer']]);
        Production::setRunning($data['order_ids'] ?? []);

        return back()->with('success', count($data['order_ids'] ?? []) ? 'Running orders updated. Their products can now be picked on the machines.' : 'No orders are running now.');
    }

    /** Adds a machine to a shift's sheet (or to every shift). */
    public function addToShift(Request $request)
    {
        $data = $request->validate([
            'machine_id' => ['required', 'integer', Rule::exists('machines', 'id')],
            'shift' => ['nullable', 'integer'],
            'all_shifts' => ['nullable', 'boolean'],
            'ideal_rate' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ], ['machine_id.required' => 'Pick the machine to add.'], ['ideal_rate' => 'ideal rate']);

        $machine = Machine::findOrFail($data['machine_id']);
        $shifts = Shift::where('is_active', true)->pluck('id');
        $targets = $shifts->isEmpty() ? collect([null])
            : ($request->boolean('all_shifts') ? $shifts : collect([$shifts->contains((int) ($data['shift'] ?? 0)) ? (int) $data['shift'] : $shifts->first()]));
        $targets->each(fn ($id) => Production::addToShift($machine, $id));
        if (($data['ideal_rate'] ?? null) !== null) {
            $machine->forceFill(['ideal_rate' => $data['ideal_rate']])->save();
        }

        return back()->with('success', "{$machine->code} added".($request->boolean('all_shifts') && $shifts->count() > 1 ? ' to every shift' : '').'. It stays on the sheet every day until you remove it.');
    }

    /** Takes a machine off one shift's sheet. */
    public function removeFromShift(Request $request, Machine $machine)
    {
        $shiftId = (int) $request->input('shift') ?: null;
        Production::removeFromShift($machine, $shiftId);

        return back()->with('success', "{$machine->code} removed from ".($shiftId ? Shift::find($shiftId)?->name.' shift' : 'the sheet').'. Its past production stays recorded.');
    }

    /** Saves the whole sheet for the date. */
    public function saveSheet(Request $request)
    {
        $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'rows' => ['nullable', 'array'],
            'rows.*.*.lines' => ['nullable', 'array', 'max:20'],
            'rows.*.*.lines.*.id' => ['nullable', 'integer'],
            'rows.*.*.lines.*.source' => ['nullable', 'string', 'max:30'],
            'rows.*.*.lines.*.quantity' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'rows.*.*.lines.*.hours' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'rows.*.*.lines.*.materials' => ['nullable', 'array', 'max:20'],
            'rows.*.*.lines.*.materials.*.item' => ['nullable', 'integer'],
            'rows.*.*.lines.*.materials.*.qty' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rows.*.*.moulds' => ['nullable', 'array', 'max:30'],
            'rows.*.*.moulds.*' => ['integer'],
            'rows.*.*.electricity_kwh' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rows.*.*.remarks' => ['nullable', 'string', 'max:500'],
        ], [
            'rows.*.*.lines.*.quantity.*' => 'Pieces must be a whole number, 0 or more.',
            'rows.*.*.lines.*.hours.*' => 'Hours must be between 0 and 24.',
            'rows.*.*.lines.*.materials.*.qty.*' => 'Raw material quantity must be a number, 0 or more.',
            'rows.*.*.electricity_kwh.*' => 'Electricity must be a number, 0 or more.',
        ]);

        $date = Carbon::parse($request->input('date'))->startOfDay();
        $result = Production::saveSheet($date, $request->input('rows', []), $request->user());

        $shiftId = (int) ($request->input('shift') ?: array_key_first($request->input('rows', []))) ?: null;

        return redirect()->route('production.index', array_filter(['date' => $date->toDateString(), 'shift' => $shiftId]))->with('success',
            ($shiftId ? Shift::find($shiftId)?->name.' shift' : 'Production').' for '.$date->format('d M Y').' saved'.($result['removed'] ? " ({$result['removed']} cleared)" : '').'. New pieces are waiting for Quality Check.');
    }

    /** Orders in the production queue: under production or completed. */
    public function queue(Request $request)
    {
        $tab = $request->query('tab', 'open');
        abort_unless(in_array($tab, ['open', 'completed', 'cancelled', 'all'], true), 404);

        $jobs = ProductionJob::withProgress()->with(['product', 'salesOrder.customer'])
            ->when($tab === 'open', fn ($q) => $q->open())
            ->when(in_array($tab, ['completed', 'cancelled'], true), fn ($q) => $q->where('status', $tab))
            ->when($request->filled('type'), fn ($q) => $q->where('product_type', $request->type))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('code', 'like', "%{$request->q}%")
                ->orWhereHas('salesOrder', fn ($o) => $o->where('code', 'like', "%{$request->q}%"))
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$request->q}%"))))
            ->orderByRaw("CASE status WHEN 'in_production' THEN 0 WHEN 'queued' THEN 1 ELSE 2 END")
            ->orderBy('id', $tab === 'open' ? 'asc' : 'desc')
            ->paginate(50)->withQueryString();

        return view('production.queue', [
            'jobs' => $jobs,
            'tab' => $tab,
            'counts' => ProductionJob::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    /** Close a job by hand, e.g. when the customer takes fewer pieces. */
    public function complete(ProductionJob $job)
    {
        if ($job->isOpen()) {
            $job->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
        }

        return back()->with('success', "{$job->code} marked completed.");
    }

    /** Machines on the production floor, and adding more from Machine Master. */
    public function machines()
    {
        $machines = Machine::where('in_production', true)->orderBy('code')->get();
        $onShifts = DB::table('production_shift_machines')->get()->groupBy('machine_id');
        $since = today()->subDays(29)->toDateString();
        $stats = ProductionEntry::where('produced_on', '>=', $since)->whereIn('machine_id', $machines->pluck('id'))
            ->selectRaw('machine_id, sum(quantity) as qty, sum(hours) as hrs, sum(electricity_kwh) as kwh')->groupBy('machine_id')->get()->keyBy('machine_id');

        return view('production.machines', [
            'machines' => $machines,
            'stats' => $stats,
            'onShifts' => $onShifts,
            'shiftNames' => Shift::pluck('name', 'id'),
            'available' => Machine::where('in_production', false)->where('status', '!=', 'inactive')->orderBy('code')->get(),
        ]);
    }

    public function addMachine(Request $request)
    {
        $data = $request->validate([
            'machine_ids' => ['required', 'array', 'min:1'],
            'machine_ids.*' => ['integer', Rule::exists('machines', 'id')->where(fn ($q) => $q->where('in_production', false))],
            'ideal_rate' => ['nullable', 'array'],
            'ideal_rate.*' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ], ['machine_ids.required' => 'Tick the machines to add.'], ['ideal_rate.*' => 'ideal rate']);

        $shifts = Shift::where('is_active', true)->pluck('id');
        $added = Machine::whereIn('id', $data['machine_ids'])->get()->each(function (Machine $m) use ($data, $shifts) {
            $m->forceFill(['ideal_rate' => $data['ideal_rate'][$m->id] ?? $m->ideal_rate])->save();
            ($shifts->isEmpty() ? collect([null]) : $shifts)->each(fn ($id) => Production::addToShift($m, $id));
        });

        return back()->with('success', $added->pluck('code')->join(', ').' added to every shift. They now appear on the shift sheets every day.');
    }

    public function updateMachine(Request $request, Machine $machine)
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(array_keys(Machine::FLOOR_STATUSES))],
            'ideal_rate' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000000'],
        ], [], ['ideal_rate' => 'ideal rate']);

        if (isset($data['status'])) {
            Production::setMachineState($machine, $data['status'], $request->user());
        }
        if (array_key_exists('ideal_rate', $data)) {
            $machine->forceFill(['ideal_rate' => $data['ideal_rate']])->save();
        }

        return back()->with('success', "{$machine->code}: ".(isset($data['status']) ? $machine->floorStatusLabel() : 'ideal rate saved').'.');
    }

    public function removeMachine(Machine $machine)
    {
        Production::removeFromShift($machine, false);

        return back()->with('success', "{$machine->code} removed from every shift. Its past production stays recorded.");
    }

    protected function date(?string $value): Carbon
    {
        try {
            $date = $value ? Carbon::parse($value)->startOfDay() : today();
        } catch (\Throwable) {
            $date = today();
        }

        return $date->greaterThan(today()) ? today() : $date;
    }
}
