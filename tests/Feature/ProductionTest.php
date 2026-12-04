<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Machine;
use App\Models\MachineStoppage;
use App\Models\Mould;
use App\Models\Product;
use App\Models\ProductionEntry;
use App\Models\ProductionJob;
use App\Models\QualityCheck;
use App\Models\SalesOrder;
use App\Models\Shift;
use App\Models\StockItem;
use App\Models\User;
use App\Support\Stock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($this->admin);
    }

    protected function product(string $type = 'bottle', array $extra = []): Product
    {
        $mould = Mould::create(['mould_type' => $type === 'preform' ? 'preform' : 'blow', 'capacity_ml' => 1000 + Product::count(), 'shape' => 'round', 'cavities' => 2, 'status' => 'active']);

        return Product::create($extra + [
            'bill_name' => ucfirst($type).' '.Product::count(), 'owner_type' => 'company', 'product_type' => $type, 'business_type' => 'manufacturing',
            'mould_id' => $mould->id, 'material' => 'PET', 'weight_grams' => 20, 'unit' => 'pcs', 'status' => 'active',
        ]);
    }

    protected function approvedOrder(Product $product, int $qty): SalesOrder
    {
        $customer = Customer::create(['company_name' => 'Asha Oils '.uniqid(), 'phone' => '9000000001', 'status' => 'active']);
        $this->post('/orders/sales', [
            'customer_id' => $customer->id, 'order_date' => today()->toDateString(), 'price_basis' => 'ex_works', 'gst_percent' => 18,
            'items' => [['product_id' => $product->id, 'quantity' => $qty, 'unit' => 'pcs', 'rate' => 5]],
        ])->assertSessionHasNoErrors();
        $order = SalesOrder::latest('id')->first();
        $order->submit($this->admin);
        $order->approve(User::factory()->create());

        return $order->fresh();
    }

    protected function floorMachine(array $extra = []): Machine
    {
        $machine = Machine::create(['machine_type' => 'blow', 'status' => 'active']);
        $this->post('/production/machines', ['machine_ids' => [$machine->id], 'ideal_rate' => [$machine->id => 1000]] + $extra)->assertSessionHasNoErrors();

        return $machine->fresh();
    }

    protected function shift(string $name = 'Day', string $start = '08:00', string $end = '20:00'): Shift
    {
        return Shift::create(['name' => $name, 'start_time' => $start, 'end_time' => $end, 'break_minutes' => 60, 'grace_minutes' => 10, 'colour' => 'sky', 'is_active' => true]);
    }

    /** Posts the day's sheet: $rows[shift id or 0][machine id] = [...]. */
    protected function sheet(array $rows, ?string $date = null)
    {
        return $this->post('/production/sheet', ['date' => $date ?? today()->toDateString(), 'rows' => $rows]);
    }

    public function test_approved_order_joins_the_queue_for_what_has_to_be_made(): void
    {
        $product = $this->product();
        Stock::move(StockItem::forProduct($product), 'production_in', 1000);

        $order = $this->approvedOrder($product, 5000);
        $job = ProductionJob::sole();
        $this->assertSame([$order->id, 4000, 'queued', 'bottle'], [$job->sales_order_id, $job->quantity, $job->status, $job->product_type]);

        $this->get('/production/queue')->assertOk()->assertSee($order->code)->assertSee('4,000');
        $this->get("/orders/sales/{$order->id}")->assertSee('Production')->assertSee($job->code);

        // Cancelling the order takes it out of the queue.
        $order->cancel($this->admin, 'Customer backed out');
        $this->assertSame('cancelled', $job->fresh()->status);
    }

    public function test_machines_are_added_once_and_can_be_paused_or_under_maintenance(): void
    {
        $a = Machine::create(['machine_type' => 'blow', 'status' => 'active']);
        $b = Machine::create(['machine_type' => 'blow', 'status' => 'active']);
        $this->get('/production')->assertOk()->assertSee('No machines on this shift yet');

        $this->post('/production/machines', ['machine_ids' => [$a->id, $b->id], 'ideal_rate' => [$a->id => 1000, $b->id => '']])->assertSessionHas('success');
        $this->assertSame([true, true, 1000.0], [$a->fresh()->in_production, $b->fresh()->in_production, (float) $a->fresh()->ideal_rate]);

        $this->patch("/production/machines/{$a->id}", ['status' => 'paused'])->assertSessionHas('success');
        $this->assertSame('paused', $a->fresh()->status);
        $this->patch("/production/machines/{$b->id}", ['status' => 'maintenance']);
        $this->get('/production/machines')->assertOk()->assertSee('Under Maintenance');
        $this->patch("/production/machines/{$b->id}", ['ideal_rate' => 1200]);
        $this->assertSame(1200.0, (float) $b->fresh()->ideal_rate);

        // Every day the sheet lists the same machines, starting blank.
        $this->get('/production?date='.today()->subDays(3)->toDateString())->assertOk()->assertSee($a->code)->assertSee($b->code)->assertSee('Paused');

        $this->delete("/production/machines/{$a->id}");
        $this->assertFalse($a->fresh()->in_production);
        $this->get('/production')->assertDontSee('rm-'.$a->id);
    }

    public function test_daily_sheet_records_production_shift_wise_and_uses_raw_material(): void
    {
        $product = $this->product();   // PET, 20 g
        $order = $this->approvedOrder($product, 5000);
        $job = ProductionJob::sole();
        $day = $this->shift('Day', '08:00', '20:00');
        $night = $this->shift('Night', '20:00', '08:00');
        $m1 = $this->floorMachine();
        $m2 = $this->floorMachine();
        $this->post('/production/running', ['order_ids' => [$order->id]])->assertSessionHas('success');
        $pet = StockItem::where('material', 'PET')->sole();
        Stock::move($pet, 'purchase_in', 100);

        $this->get("/production?shift={$night->id}")->assertOk()->assertSee('Night shift')->assertSee($m1->code)->assertSee($order->code);

        // Only rows with figures are recorded; blank rows are not.
        $this->sheet([
            $day->id => [
                $m1->id => ['source' => "job:{$job->id}", 'quantity' => 1100, 'hours' => 11, 'materials' => [['item' => $pet->id, 'qty' => 22.5]], 'electricity_kwh' => 140],
                $m2->id => ['source' => "job:{$job->id}", 'quantity' => '', 'hours' => 11, 'materials' => [], 'electricity_kwh' => ''],
            ],
            $night->id => [
                $m1->id => ['source' => "job:{$job->id}", 'quantity' => 900, 'hours' => 11, 'materials' => [['item' => $pet->id, 'qty' => 18]], 'electricity_kwh' => 120],
                $m2->id => ['source' => '', 'quantity' => '', 'hours' => 11],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame(2, ProductionEntry::count());
        $dayEntry = ProductionEntry::where('shift_id', $day->id)->sole();
        $this->assertSame([$product->id, 'bottle', 'pending', 100.0], [$dayEntry->product_id, $dayEntry->product_type, $dayEntry->qc_status, $dayEntry->rate()]);
        $this->assertSame([59.5, 'in_production'], [(float) $pet->fresh()->quantity, $job->fresh()->status]);
        $this->get('/production')->assertSee('2,000')->assertSee('260 kWh')->assertSee('Product-wise production')->assertSee('Machine-wise production');

        // Correcting the sheet updates the same entries and moves stock by the difference; clearing a row removes it.
        $this->sheet([
            $day->id => [$m1->id => ['source' => "job:{$job->id}", 'quantity' => 1000, 'hours' => 11, 'materials' => [['item' => $pet->id, 'qty' => 20]], 'electricity_kwh' => 140]],
            $night->id => [$m1->id => ['source' => "job:{$job->id}", 'quantity' => '', 'hours' => 11, 'materials' => [], 'electricity_kwh' => '']],
        ])->assertSessionHasNoErrors();
        $this->assertSame([1, 1000, 80.0], [ProductionEntry::count(), $dayEntry->fresh()->quantity, (float) $pet->fresh()->quantity]);

        // Another day starts blank, with each machine's last order already picked.
        $this->get('/production?date='.today()->subDays(2)->toDateString())->assertSee('value="job:'.$job->id.'" selected', false)->assertDontSee('value="1000"', false);

        // Not enough raw material: nothing on the sheet is saved.
        $this->sheet([$day->id => [
            $m2->id => ['source' => "job:{$job->id}", 'quantity' => 100, 'hours' => 1, 'materials' => [['item' => $pet->id, 'qty' => 2]]],
            $m1->id => ['source' => "job:{$job->id}", 'quantity' => 100, 'hours' => 1, 'materials' => [['item' => $pet->id, 'qty' => 500]]],
        ]], today()->subDay()->toDateString())->assertSessionHasErrors("rows.{$day->id}.{$m1->id}.materials");
        $this->assertSame([1, 80.0], [ProductionEntry::count(), (float) $pet->fresh()->quantity]);

        // A row with figures needs the order or product.
        $this->sheet([$day->id => [$m2->id => ['source' => '', 'quantity' => 50, 'hours' => 1]]])->assertSessionHasErrors("rows.{$day->id}.{$m2->id}.source");
    }

    public function test_quality_check_sends_approved_pieces_to_stock_and_completes_the_order(): void
    {
        $product = $this->product();
        $this->approvedOrder($product, 1000);
        $job = ProductionJob::sole();
        $machine = $this->floorMachine();
        $row = fn ($qty) => [0 => [$machine->id => ['source' => "job:{$job->id}", 'quantity' => $qty, 'hours' => 8]]];

        $this->sheet($row(800))->assertSessionHasNoErrors();
        $first = ProductionEntry::sole();
        $this->get('/quality')->assertOk()->assertSee('Waiting for Quality Check')->assertSee('800');

        // Must add up, and a rejection needs a reason.
        $this->post("/quality/{$first->id}", ['approved_qty' => 700, 'rejected_qty' => 50])->assertSessionHas('error');
        $this->post("/quality/{$first->id}", ['approved_qty' => 750, 'rejected_qty' => 50])->assertSessionHas('error');
        $this->post("/quality/{$first->id}", ['approved_qty' => 750, 'rejected_qty' => 50, 'reject_reason' => 'Black spots'])->assertSessionHas('success');

        $finished = StockItem::forProduct($product);
        $this->assertSame([750.0, 'in_production'], [(float) $finished->fresh()->quantity, $job->fresh()->status]);

        // A checked row is locked on the sheet: saving again doesn't change it.
        $this->get('/production')->assertSee('QC done');
        $this->sheet($row(5))->assertSessionHasNoErrors();
        $this->assertSame(800, $first->fresh()->quantity);

        $this->sheet($row(250), today()->subDay()->toDateString());
        $this->post('/quality/'.ProductionEntry::latest('id')->value('id'), ['approved_qty' => 250, 'rejected_qty' => 0]);
        $this->assertSame([1000.0, 'completed'], [(float) $finished->fresh()->quantity, $job->fresh()->status]);
        $this->get('/production/queue?tab=completed')->assertSee($job->code);
    }

    public function test_quality_results_are_kept_separate_for_each_type_of_product(): void
    {
        $bottle = $this->product('bottle');
        $preform = $this->product('preform');
        $m1 = $this->floorMachine();
        $m2 = $this->floorMachine();
        $this->sheet([0 => [
            $m1->id => ['source' => "product:{$bottle->id}", 'quantity' => 500, 'hours' => 5],
            $m2->id => ['source' => "product:{$preform->id}", 'quantity' => 900, 'hours' => 5],
        ]])->assertSessionHasNoErrors();

        foreach ([[$bottle, 20], [$preform, 100]] as [$product, $rejected]) {
            $entry = ProductionEntry::where('product_id', $product->id)->sole();
            $this->post("/quality/{$entry->id}", ['approved_qty' => $entry->quantity - $rejected, 'rejected_qty' => $rejected, 'reject_reason' => 'Short shot']);
        }

        $this->assertEquals(['bottle' => 480, 'preform' => 800], QualityCheck::pluck('approved_qty', 'product_type')->all());
        $this->get('/quality?type=preform')->assertOk()->assertSee('Preform')->assertSee('800')->assertSee('100')->assertDontSee($bottle->name);
    }

    public function test_sheet_opens_with_products_but_no_orders_in_the_queue(): void
    {
        $product = $this->product();
        $this->floorMachine();
        $this->assertSame(0, ProductionJob::count());

        $this->get('/production')->assertOk()->assertSee('Day shift')->assertSee($product->name)->assertSee('No approved orders waiting');
    }

    public function test_running_orders_offer_their_products_on_the_machines(): void
    {
        $a = $this->product();
        $b = $this->product();
        $orderA = $this->approvedOrder($a, 1000);
        $orderB = $this->approvedOrder($b, 2000);
        $this->floorMachine();
        [$jobA, $jobB] = [ProductionJob::where('product_id', $a->id)->sole(), ProductionJob::where('product_id', $b->id)->sole()];

        $this->get('/production')->assertSee($orderA->code)->assertDontSee('value="job:'.$jobA->id.'"', false);

        // Several orders can run at once; unticking one takes it off the machines.
        $this->post('/production/running', ['order_ids' => [$orderA->id, $orderB->id]]);
        $this->assertSame([true, true], [$jobA->fresh()->running, $jobB->fresh()->running]);
        $this->get('/production')->assertSee('value="job:'.$jobA->id.'"', false)->assertSee('value="job:'.$jobB->id.'"', false);

        $this->post('/production/running', ['order_ids' => [$orderB->id]]);
        $this->get('/production')->assertDontSee('value="job:'.$jobA->id.'"', false)->assertSee('value="job:'.$jobB->id.'"', false);
    }

    public function test_machines_are_added_to_and_removed_from_each_shift(): void
    {
        $day = $this->shift('Day', '08:00', '20:00');
        $night = $this->shift('Night', '20:00', '08:00');
        $m = Machine::create(['machine_type' => 'blow', 'machine_category' => 'semi_automatic', 'status' => 'active']);

        $this->post('/production/shift-machines', ['machine_id' => $m->id, 'shift' => $night->id, 'ideal_rate' => 500])->assertSessionHas('success');
        $this->assertSame(500.0, (float) $m->fresh()->ideal_rate);
        $this->get("/production?shift={$night->id}")->assertSee($m->code)->assertSee('Semi Automatic')->assertSee('5,500'); // 500/h × 11 h
        $this->get("/production?shift={$day->id}")->assertSee('No machines on this shift yet');

        $this->post('/production/shift-machines', ['machine_id' => $m->id, 'shift' => $day->id, 'all_shifts' => 1]);
        $this->get("/production?shift={$day->id}")->assertSee('rm-'.$m->id);

        $this->delete("/production/shift-machines/{$m->id}", ['shift' => $night->id])->assertSessionHas('success');
        $this->get("/production?shift={$night->id}")->assertSee('No machines on this shift yet');
        $this->assertTrue($m->fresh()->in_production); // still on the Day shift
    }

    public function test_pause_and_maintenance_buttons_time_the_stoppages(): void
    {
        $day = $this->shift('Day', '08:00', '20:00');
        $product = $this->product();
        $m = $this->floorMachine();
        $this->travelTo(today()->setTime(9, 0));
        $this->get('/production')->assertSee('Running now')->assertSee('data-state-btn="paused"', false)->assertDontSee('[paused_hours]', false);

        // Paused 9:00–10:30, maintenance 12:00–13:00, paused again 15:00–15:30: any number of times.
        $state = fn ($s) => $this->postJson("/production/machines/{$m->id}/state", ['state' => $s, 'date' => today()->toDateString(), 'shift' => $day->id])->assertOk();
        $state('paused')->assertJson(['status' => 'paused', 'open_kind' => 'paused']);
        $this->assertSame('paused', $m->fresh()->status);
        $this->travelTo(today()->setTime(10, 30));
        $state('active')->assertJson(['status' => 'active', 'paused' => 1.5, 'open_kind' => null]);
        $this->travelTo(today()->setTime(12, 0));
        $state('maintenance');
        $this->travelTo(today()->setTime(13, 0));
        $state('active');
        $this->travelTo(today()->setTime(15, 0));
        $state('paused');
        $this->travelTo(today()->setTime(15, 30));
        $state('active');
        $this->assertSame(3, MachineStoppage::count());

        $this->sheet([$day->id => [$m->id => ['source' => "product:{$product->id}", 'quantity' => 8000, 'hours' => 8]]])->assertSessionHasNoErrors();
        $e = ProductionEntry::sole();
        $this->assertSame([8.0, 2.0, 1.0, 1000.0], [(float) $e->hours, (float) $e->paused_hours, (float) $e->maintenance_hours, $e->rate()]);
        $this->get('/production')->assertSee('Machine-wise production');

        // A machine still under maintenance when the shift ends: counted up to the shift end, saved without a product.
        $other = $this->floorMachine();
        $this->travelTo(today()->setTime(16, 0));
        $this->postJson("/production/machines/{$other->id}/state", ['state' => 'maintenance'])->assertOk();
        $this->travelTo(today()->setTime(21, 0));
        $this->sheet([$day->id => [$other->id => ['source' => '', 'quantity' => '', 'hours' => 0]]])->assertSessionHasNoErrors();
        $down = ProductionEntry::where('machine_id', $other->id)->sole();
        $this->assertSame([null, 0, 4.0, 'done'], [$down->product_id, $down->quantity, (float) $down->maintenance_hours, $down->qc_status]);

        // The Machines tab buttons are timed the same way.
        $this->patch("/production/machines/{$other->id}", ['status' => 'active']);
        $this->assertNotNull(MachineStoppage::where('machine_id', $other->id)->sole()->ended_at);
    }

    public function test_a_machine_row_can_use_several_raw_materials(): void
    {
        $product = $this->product();
        $m = $this->floorMachine();
        $pet = StockItem::create(['name' => 'PET Resin', 'kind' => 'raw_material', 'material' => 'PET', 'unit' => 'kg', 'status' => 'active']);
        $mb = StockItem::create(['name' => 'Blue Masterbatch', 'kind' => 'raw_material', 'unit' => 'kg', 'status' => 'active']);
        $label = StockItem::create(['name' => 'Labels', 'kind' => 'packing', 'unit' => 'pcs', 'status' => 'active']);
        Stock::move($pet, 'purchase_in', 100);
        Stock::move($mb, 'purchase_in', 5);
        Stock::move($label, 'purchase_in', 1000);

        $this->get('/production')->assertSee('Blue Masterbatch')->assertSee('+ Add raw material');

        $row = fn ($lines) => [0 => [$m->id => ['source' => "product:{$product->id}", 'quantity' => 1000, 'hours' => 8, 'materials' => $lines]]];
        $this->sheet($row([['item' => $pet->id, 'qty' => 20], ['item' => $mb->id, 'qty' => 0.4], ['item' => $label->id, 'qty' => 500], ['item' => '', 'qty' => '']]))->assertSessionHasNoErrors();
        $e = ProductionEntry::sole();
        $this->assertSame(3, $e->materials()->count());
        $this->assertSame([80.0, 4.6, 500.0, 20.4], [(float) $pet->fresh()->quantity, (float) $mb->fresh()->quantity, (float) $label->fresh()->quantity, (float) $e->fresh()->raw_kg]);
        $this->get('/production')->assertSee('Labels: <strong>500</strong>', false);

        // Correcting: masterbatch and labels dropped, more PET; stock moves by the difference.
        $this->sheet($row([['item' => $pet->id, 'qty' => 25]]))->assertSessionHasNoErrors();
        $this->assertSame([75.0, 5.0, 1000.0], [(float) $pet->fresh()->quantity, (float) $mb->fresh()->quantity, (float) $label->fresh()->quantity]);

        // Not enough of one material: nothing changes.
        $this->sheet($row([['item' => $pet->id, 'qty' => 30], ['item' => $mb->id, 'qty' => 50]]))->assertSessionHasErrors("rows.0.{$m->id}.materials");
        $this->assertSame([75.0, 5.0], [(float) $pet->fresh()->quantity, (float) $mb->fresh()->quantity]);

        // A quantity needs its material.
        $this->sheet($row([['item' => '', 'qty' => 3]]))->assertSessionHasErrors("rows.0.{$m->id}.materials");
    }

    public function test_rights_are_enforced(): void
    {
        $viewer = User::factory()->create();
        $viewer->permissions()->create(['module' => 'production', 'can_show' => true, 'can_view' => true]);
        $this->actingAs($viewer);

        $this->get('/production')->assertOk()->assertDontSee('Save sheet');
        $this->post('/production/sheet', ['date' => today()->toDateString()])->assertForbidden();
        $this->post('/production/machines', [])->assertForbidden();
        $this->post('/production/running', [])->assertForbidden();
        $this->post('/production/shift-machines', [])->assertForbidden();
        $this->get('/quality')->assertForbidden();
    }
}
