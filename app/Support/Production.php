<?php

namespace App\Support;

use App\Models\Machine;
use App\Models\MachineStoppage;
use App\Models\Mould;
use App\Models\Product;
use App\Models\ProductionEntry;
use App\Models\ProductionJob;
use App\Models\ProductionSheetMould;
use App\Models\QualityCheck;
use App\Models\SalesOrder;
use App\Models\Shift;
use App\Models\StockItem;
use App\Models\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The production flow: an approved order joins the queue (one job per product to make) → machines record what
 * they made each shift (raw material comes out of stock) → Quality Check approves or rejects the pieces →
 * approved pieces go into finished stock and the job completes once enough are approved.
 */
class Production
{
    /** Puts an approved order's manufactured products in the queue, for the pieces not already in stock. */
    public static function queueOrder(SalesOrder $order, ?User $by = null): Collection
    {
        if (ProductionJob::where('sales_order_id', $order->id)->exists()) {
            return collect();
        }

        $jobs = collect();
        foreach (MaterialPlanner::plan($order->fresh())['lines'] as $line) {
            if ($line['to_make'] <= 0 || $line['finished']->isBought()) {
                continue;
            }
            $job = new ProductionJob([
                'sales_order_id' => $order->id, 'sales_order_item_id' => $line['item']->id, 'product_id' => $line['product']->id,
                'product_type' => $line['product']->product_type ?: 'other', 'quantity' => $line['to_make'],
                'note' => $line['from_stock'] ? number_format($line['from_stock']).' of '.number_format($line['ordered']).' ordered come from stock.' : null,
            ]);
            $job->status = 'queued';
            $job->created_by = $by?->id;
            $job->save();
            $jobs->push($job);
        }

        return $jobs;
    }

    /** The order was cancelled: its unfinished jobs leave the queue. What was already made stays recorded. */
    public static function cancelOrder(SalesOrder $order): void
    {
        ProductionJob::where('sales_order_id', $order->id)->open()->update(['status' => 'cancelled', 'updated_at' => now()]);
    }

    /**
     * Saves a shift sheet: $rows[shift id (0 = no shift)][machine id] = [
     *   lines: [[id, source, quantity, hours (running), materials: [[item, qty], …]], …],  one per product made
     *   electricity_kwh, moulds: [mould id, …] ].
     * Each product line is one production entry (so Quality Check, orders and stock work per product). The machine's
     * electricity and its paused / maintenance hours (from its stoppages) go on its first line. A filled line creates
     * or updates its entry, a blank or removed line deletes it. Raw material stock follows the change. Lines already
     * quality-checked are left alone. All or nothing: any problem rolls the whole sheet back and is reported against its line.
     *
     * @return array{saved: int, removed: int}
     *
     * @throws ValidationException
     */
    public static function saveSheet(Carbon $date, array $rows, ?User $by): array
    {
        return DB::transaction(function () use ($date, $rows, $by) {
            $errors = [];
            $saved = $removed = 0;

            foreach ($rows as $shiftKey => $machines) {
                $shiftId = (int) $shiftKey ?: null;
                $shift = $shiftId ? Shift::find($shiftId) : null;
                $down = self::downtime(collect(array_keys((array) $machines)), $date, $shift);

                foreach ((array) $machines as $machineId => $row) {
                    $key = "rows.{$shiftKey}.{$machineId}";
                    $machine = Machine::find($machineId);
                    if (! $machine) {
                        continue;
                    }

                    if (array_key_exists('moulds', (array) $row) || array_key_exists('moulds_sent', (array) $row)) {
                        self::saveMoulds($date, $shiftId, $machine, (array) ($row['moulds'] ?? []), $by);
                    }

                    $existing = ProductionEntry::with('qualityCheck')->whereDate('produced_on', $date)->where('machine_id', $machine->id)
                        ->when($shiftId, fn ($q) => $q->where('shift_id', $shiftId), fn ($q) => $q->whereNull('shift_id'))->orderBy('id')->get();
                    $locked = $existing->filter(fn ($e) => $e->qualityCheck); // already checked by QC: left alone
                    $open = $existing->reject(fn ($e) => $e->qualityCheck)->keyBy('id');

                    $kwh = ($row['electricity_kwh'] ?? '') === '' || $row['electricity_kwh'] === null ? null : round((float) $row['electricity_kwh'], 2);
                    $paused = max(0, round(($down[$machine->id]['paused'] ?? 0) - $locked->sum(fn ($e) => (float) $e->paused_hours), 2));
                    $maint = max(0, round(($down[$machine->id]['maintenance'] ?? 0) - $locked->sum(fn ($e) => (float) $e->maintenance_hours), 2));

                    $lines = [];
                    $firstHours = null;
                    foreach ((array) ($row['lines'] ?? []) as $i => $line) {
                        $lk = "{$key}.lines.{$i}";
                        $qty = (int) ($line['quantity'] ?? 0);
                        $hours = round((float) ($line['hours'] ?? 0), 2);
                        $firstHours ??= $hours;
                        $source = trim((string) ($line['source'] ?? ''));

                        // Raw materials: item => quantity (the same item twice is added up).
                        $materials = [];
                        foreach ((array) ($line['materials'] ?? []) as $m) {
                            $itemId = (int) ($m['item'] ?? 0);
                            $q = round((float) ($m['qty'] ?? 0), 3);
                            if ($itemId && $q > 0) {
                                $materials[$itemId] = ($materials[$itemId] ?? 0) + $q;
                            } elseif ($q > 0) {
                                $errors["{$lk}.materials"] = "{$machine->code}: pick the raw material for each quantity entered.";
                            }
                        }
                        if (isset($errors["{$lk}.materials"])) {
                            continue;
                        }
                        $items = StockItem::whereIn('id', array_keys($materials))->where('kind', '!=', 'finished')->pluck('unit', 'id');
                        if ($items->count() !== count($materials)) {
                            $errors["{$lk}.materials"] = "{$machine->code}: a raw material picked is not in Inventory.";

                            continue;
                        }

                        // Blank line: no product, nothing produced, nothing used.
                        if ($source === '' && $qty <= 0 && ! $materials) {
                            continue;
                        }

                        [$job, $product] = self::source($source);
                        if (! $product) {
                            $errors["{$lk}.source"] = "{$machine->code}: pick the product being made.";

                            continue;
                        }

                        $lines[] = [
                            'key' => $lk,
                            'entry' => $open->get((int) ($line['id'] ?? 0)),
                            'data' => [
                                'production_job_id' => $job?->id, 'product_id' => $product->id, 'product_type' => $product->product_type ?: 'other',
                                'quantity' => $qty, 'hours' => $hours,
                                'raw_kg' => collect($materials)->filter(fn ($q, $id) => $items[$id] === 'kg')->sum(),
                                'raw_stock_item_id' => array_key_first($materials),
                            ],
                            'materials' => $materials,
                        ];
                    }

                    // Nothing made, but the machine used power or stood stopped: one entry without a product keeps that.
                    if (! $lines && ($kwh || $paused > 0 || $maint > 0)) {
                        $lines[] = [
                            'key' => "{$key}.lines.0", 'entry' => $open->first(),
                            'data' => ['production_job_id' => null, 'product_id' => null, 'product_type' => null, 'quantity' => 0, 'hours' => $firstHours ?? 0, 'raw_kg' => 0, 'raw_stock_item_id' => null],
                            'materials' => [],
                        ];
                    }

                    $totalHours = collect($lines)->sum(fn ($l) => $l['data']['hours']) + $locked->sum(fn ($e) => (float) $e->hours + (float) $e->paused_hours + (float) $e->maintenance_hours);
                    if ($totalHours + $paused + $maint > 24.01) {
                        $errors["{$key}.hours"] = "{$machine->code}: running + paused + maintenance hours come to more than 24.";
                    }
                    if ($errors) {
                        continue; // the sheet is rolled back anyway; keep checking the other rows
                    }

                    // Lines taken off the sheet go first, so their raw material is back in stock before it is used again.
                    $kept = collect($lines)->pluck('entry')->filter()->pluck('id');
                    foreach ($open->except($kept->all()) as $gone) {
                        self::removeEntry($gone, $by);
                        $removed++;
                    }

                    foreach ($lines as $n => $l) {
                        try {
                            self::writeEntry($l['entry'], $l['data'] + [
                                'produced_on' => $date->toDateString(), 'shift_id' => $shiftId, 'machine_id' => $machine->id,
                                // The machine's own figures go on its first line only, so totals add up.
                                'electricity_kwh' => $n === 0 ? $kwh : null,
                                'paused_hours' => $n === 0 ? $paused : 0,
                                'maintenance_hours' => $n === 0 ? $maint : 0,
                                'remarks' => $row['remarks'] ?? null,
                            ], $l['materials'], $by);
                            $saved++;
                        } catch (DomainException $e) {
                            $errors["{$l['key']}.materials"] = "{$machine->code}: ".$e->getMessage();
                        }
                    }
                }
            }

            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            return ['saved' => $saved, 'removed' => $removed];
        });
    }

    /** The moulds a machine used in a shift on a date: replaces what was saved before. */
    public static function saveMoulds(Carbon $date, ?int $shiftId, Machine $machine, array $mouldIds, ?User $by): void
    {
        $ids = Mould::whereIn('id', array_unique(array_map('intval', $mouldIds)))->pluck('id');
        $scope = ProductionSheetMould::whereDate('produced_on', $date)->where('machine_id', $machine->id)
            ->when($shiftId, fn ($q) => $q->where('shift_id', $shiftId), fn ($q) => $q->whereNull('shift_id'));

        $scope->clone()->whereNotIn('mould_id', $ids)->delete();
        $have = $scope->clone()->pluck('mould_id');
        foreach ($ids->diff($have) as $id) {
            ProductionSheetMould::create([
                'produced_on' => $date->toDateString(), 'shift_id' => $shiftId, 'machine_id' => $machine->id, 'mould_id' => $id, 'created_by' => $by?->id,
            ]);
        }
    }

    /**
     * The moulds each machine used last time it was on a sheet, so a new shift starts with them.
     *
     * @return array<int, array<int>> machine id => mould ids
     */
    public static function lastMoulds(Collection $machineIds): array
    {
        if ($machineIds->isEmpty()) {
            return [];
        }
        $out = [];
        foreach ($machineIds as $machineId) {
            $last = ProductionSheetMould::where('machine_id', $machineId)->orderByDesc('produced_on')->orderByDesc('id')->first();
            if ($last) {
                $out[$machineId] = ProductionSheetMould::where('machine_id', $machineId)->whereDate('produced_on', $last->produced_on)
                    ->where('shift_id', $last->shift_id)->pluck('mould_id')->all();
            }
        }

        return $out;
    }

    /** "job:12" (a running order's product) or "product:5" (making for stock). */
    public static function source(?string $value): array
    {
        [$kind, $id] = array_pad(explode(':', (string) $value, 2), 2, null);
        if ($kind === 'job' && ($job = ProductionJob::with('product')->find((int) $id))) {
            return [$job, $job->product];
        }

        return [null, $kind === 'product' ? Product::find((int) $id) : null];
    }

    /** Creates or updates one sheet row, moving each raw material's stock by the difference. */
    protected static function writeEntry(?ProductionEntry $entry, array $data, array $materials, ?User $by): ProductionEntry
    {
        $entry ??= new ProductionEntry;
        $before = $entry->exists ? $entry->materials()->pluck('quantity', 'stock_item_id')->map(fn ($q) => (float) $q)->all() : [];
        $oldJob = $entry->production_job_id;

        $entry->fill($data);
        $entry->created_by ??= $by?->id;
        $entry->qc_status = $entry->quantity > 0 ? 'pending' : 'done'; // nothing to check when nothing was made
        $entry->save();
        $entry->load('machine', 'shift', 'job');

        $ref = ['moved_on' => $entry->produced_on, 'sales_order_id' => $entry->job?->sales_order_id, 'reference' => 'PROD-'.$entry->id];
        $note = "{$entry->machine->code}, ".$entry->produced_on->format('d M').($entry->shift ? ", {$entry->shift->name}" : '');

        // Return what is no longer used first, then take out what is used more.
        $diffs = [];
        foreach (array_keys($before + $materials) as $itemId) {
            $diff = round(($materials[$itemId] ?? 0) - ($before[$itemId] ?? 0), 3);
            if (abs($diff) > 0.0005) {
                $diffs[$itemId] = $diff;
            }
        }
        asort($diffs);
        foreach ($diffs as $itemId => $diff) {
            $item = StockItem::findOrFail($itemId);
            try {
                Stock::move($item, $diff > 0 ? 'issue' : 'return_in', abs($diff), $by, $ref + ['note' => ($diff > 0 ? 'Used: ' : 'Production sheet corrected: ').$note]);
            } catch (DomainException $e) {
                throw new DomainException("{$item->name}: ".$e->getMessage());
            }
        }

        $entry->materials()->delete();
        foreach ($materials as $itemId => $q) {
            $entry->materials()->create(['stock_item_id' => $itemId, 'quantity' => $q]);
        }

        foreach (array_unique(array_filter([$oldJob, $entry->production_job_id])) as $jobId) {
            self::refreshJob(ProductionJob::find($jobId));
        }

        return $entry;
    }

    /** A row was cleared: the entry goes and its raw materials return to stock. */
    protected static function removeEntry(ProductionEntry $entry, ?User $by): void
    {
        foreach ($entry->materials()->with('item')->get() as $line) {
            Stock::move($line->item, 'return_in', $line->quantity, $by, [
                'moved_on' => $entry->produced_on, 'sales_order_id' => $entry->job?->sales_order_id, 'reference' => 'PROD-'.$entry->id,
                'note' => "Production sheet cleared ({$entry->machine->code}, ".$entry->produced_on->format('d M').')',
            ]);
        }
        $job = $entry->job;
        $entry->delete();
        if ($job) {
            self::refreshJob($job);
        }
    }

    /**
     * What each machine was last making (a running order's product, or a product for stock), so a new day's sheet
     * starts with it. One query for all machines.
     *
     * @return array<int, string> machine id => source value
     */
    public static function lastSources(Collection $machineIds): array
    {
        if ($machineIds->isEmpty()) {
            return [];
        }
        $lastIds = ProductionEntry::whereIn('machine_id', $machineIds)->whereNotNull('product_id')
            ->selectRaw('max(id) as id')->groupBy('machine_id')->pluck('id');

        $out = [];
        foreach (ProductionEntry::with('job')->whereIn('id', $lastIds)->get() as $last) {
            if ($last->job) {
                if ($last->job->isOpen() && $last->job->running) {
                    $out[$last->machine_id] = 'job:'.$last->job->id;
                }
            } else {
                $out[$last->machine_id] = 'product:'.$last->product_id;
            }
        }

        return $out;
    }

    /** When a shift runs on a date: [start, end]. No shift = the whole day. Overnight shifts end the next morning. */
    public static function shiftWindow(Carbon $date, ?Shift $shift): array
    {
        if (! $shift) {
            return [$date->copy()->startOfDay(), $date->copy()->addDay()->startOfDay()];
        }
        $start = Carbon::parse($date->toDateString().' '.$shift->start_time);

        return [$start, $start->copy()->addMinutes(Shift::minutesBetween($shift->start_time, $shift->end_time))];
    }

    /**
     * Paused and maintenance hours of each machine within a shift on a date, from its stoppages
     * (a stoppage still going counts until now).
     *
     * @return array<int, array{paused: float, maintenance: float, open: ?MachineStoppage, open_hours: float}>
     */
    public static function downtime(Collection $machineIds, Carbon $date, ?Shift $shift): array
    {
        [$from, $to] = self::shiftWindow($date, $shift);
        $out = [];
        $stops = MachineStoppage::whereIn('machine_id', $machineIds)->where('started_at', '<', $to)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $from))->orderBy('started_at')->get();

        foreach ($stops as $s) {
            $h = $s->hoursWithin($from, $to);
            $row = $out[$s->machine_id] ?? ['paused' => 0.0, 'maintenance' => 0.0, 'open' => null, 'open_hours' => 0.0];
            $row[$s->kind] += $h;
            if (! $s->ended_at) {
                $row['open'] = $s;
                $row['open_hours'] = $h;
            }
            $out[$s->machine_id] = $row;
        }

        return $out;
    }

    /**
     * Runs, pauses or puts a machine under maintenance, from now. The stoppage going on (if any) ends now;
     * pausing or maintenance starts a new one. Can be done any number of times a shift.
     */
    public static function setMachineState(Machine $machine, string $state, ?User $by): void
    {
        DB::transaction(function () use ($machine, $state, $by) {
            $now = now();
            $open = MachineStoppage::where('machine_id', $machine->id)->whereNull('ended_at')->get();
            if ($open->count() === 1 && $open->first()->kind === $state) {
                return; // already so
            }
            foreach ($open as $s) {
                $s->forceFill(['ended_at' => $now, 'ended_by' => $by?->id])->save();
            }
            if ($state !== 'active') {
                $stop = new MachineStoppage(['machine_id' => $machine->id, 'kind' => $state, 'started_at' => $now]);
                $stop->started_by = $by?->id;
                $stop->save();
            }
            $machine->forceFill(['status' => $state])->save();
        });
    }

    /** The orders running on the floor: their open jobs are offered on the sheets; the rest are not. */
    public static function setRunning(array $salesOrderIds): void
    {
        ProductionJob::open()->update(['running' => false]);
        if ($salesOrderIds) {
            ProductionJob::open()->whereIn('sales_order_id', $salesOrderIds)->update(['running' => true]);
        }
    }

    /** Machines on a shift's sheet (null = the Day sheet when no shifts are set up). */
    public static function shiftMachineIds(?int $shiftId): Collection
    {
        return DB::table('production_shift_machines')
            ->when($shiftId, fn ($q) => $q->where('shift_id', $shiftId), fn ($q) => $q->whereNull('shift_id'))->pluck('machine_id');
    }

    public static function addToShift(Machine $machine, ?int $shiftId): bool
    {
        if (self::shiftMachineIds($shiftId)->contains($machine->id)) {
            return false;
        }
        DB::table('production_shift_machines')->insert(['shift_id' => $shiftId, 'machine_id' => $machine->id, 'created_at' => now(), 'updated_at' => now()]);
        $machine->forceFill(['in_production' => true, 'status' => $machine->status === 'inactive' ? 'active' : $machine->status])->save();

        return true;
    }

    /** Takes a machine off a shift's sheet (or every sheet when $shiftId is false). Past production stays. */
    public static function removeFromShift(Machine $machine, int|null|false $shiftId): void
    {
        DB::table('production_shift_machines')->where('machine_id', $machine->id)
            ->when($shiftId !== false, fn ($q) => $shiftId ? $q->where('shift_id', $shiftId) : $q->whereNull('shift_id'))->delete();
        $machine->forceFill(['in_production' => DB::table('production_shift_machines')->where('machine_id', $machine->id)->exists()])->save();
    }

    /**
     * QC result: approved pieces wait for packing (they go into finished stock when packed, see Packaging::pack);
     * semi-rejected (reusable) pieces go into the product's "Reusable – …" stock item; rejected pieces are written off.
     * The job completes once enough are approved.
     */
    public static function check(ProductionEntry $entry, int $approved, int $rejected, ?string $reason, ?User $by, $checkedOn = null, int $semi = 0): QualityCheck
    {
        if ($entry->qc_status !== 'pending') {
            throw new DomainException('This production has already been checked.');
        }
        if ($approved + $semi + $rejected !== $entry->quantity) {
            throw new DomainException('Approved + semi-rejected + rejected must equal the '.number_format($entry->quantity).' pieces produced.');
        }

        return DB::transaction(function () use ($entry, $approved, $rejected, $semi, $reason, $by, $checkedOn) {
            $qc = new QualityCheck([
                'production_entry_id' => $entry->id, 'product_id' => $entry->product_id, 'product_type' => $entry->product_type,
                'checked_on' => $checkedOn ?? today(), 'approved_qty' => $approved, 'rejected_qty' => $rejected,
                'semi_rejected_qty' => $semi, 'reject_reason' => $reason,
            ]);
            $qc->checked_by = $by?->id;
            $qc->save();
            $entry->forceFill(['qc_status' => 'done'])->save();

            if ($semi > 0) {
                Stock::move(StockItem::reusableFor($entry->product), 'qc_reusable', $semi, $by, [
                    'moved_on' => $qc->checked_on, 'sales_order_id' => $entry->job?->sales_order_id, 'reference' => 'QC-'.$qc->id,
                    'note' => "Semi-rejected (reusable) at QC; made on {$entry->machine->code}, ".$entry->produced_on->format('d M Y').($reason ? " — {$reason}" : ''),
                ]);
            }

            if ($entry->job) {
                self::refreshJob($entry->job);
            }

            return $qc;
        });
    }

    /** Queued until something is made; under production until enough pieces pass QC; then completed. */
    public static function refreshJob(ProductionJob $job): void
    {
        if (! in_array($job->status, ['queued', 'in_production'], true)) {
            return; // completed (automatically or by hand) or cancelled stays so
        }

        $job = ProductionJob::withProgress()->find($job->id);
        $status = match (true) {
            (int) $job->approved_qty >= $job->quantity => 'completed',
            (int) $job->produced_qty > 0 => 'in_production',
            default => 'queued',
        };
        $job->forceFill(['status' => $status, 'completed_at' => $status === 'completed' ? ($job->completed_at ?? now()) : null])->save();
    }
}
