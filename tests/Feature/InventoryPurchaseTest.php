<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ledger;
use App\Models\Mould;
use App\Models\Product;
use App\Models\PurchaseRequest;
use App\Models\SalesOrder;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Stock;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryPurchaseTest extends TestCase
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

    protected function pet(): StockItem
    {
        return StockItem::where('kind', 'raw_material')->where('material', 'PET')->sole();
    }

    protected function product(array $extra = []): Product
    {
        $mould = Mould::create(['mould_type' => 'blow', 'capacity_ml' => 1000 + Product::count(), 'shape' => 'round', 'cavities' => 2, 'status' => 'active']);

        return Product::create($extra + [
            'bill_name' => '1 L Bottle', 'owner_type' => 'company', 'product_type' => 'bottle', 'business_type' => 'manufacturing',
            'mould_id' => $mould->id, 'material' => 'PET', 'weight_grams' => 32, 'unit' => 'pcs', 'status' => 'active',
        ]);
    }

    protected function order(Product $product, int $qty, ?Customer $customer = null): SalesOrder
    {
        $customer ??= Customer::create(['company_name' => 'Asha Oils '.uniqid(), 'phone' => '9000000001', 'status' => 'active']);
        $this->post('/orders/sales', [
            'customer_id' => $customer->id, 'order_date' => today()->toDateString(), 'price_basis' => 'ex_works', 'gst_percent' => 18,
            'items' => [['product_id' => $product->id, 'quantity' => $qty, 'unit' => 'pcs', 'rate' => 5]],
        ])->assertSessionHasNoErrors();

        return SalesOrder::latest('id')->first();
    }

    public function test_raw_materials_exist_and_products_get_a_finished_goods_item(): void
    {
        $this->assertEqualsCanonicalizing(['PET', 'HDPE', 'PP'], StockItem::where('kind', 'raw_material')->pluck('material')->all());

        $product = $this->product();
        $finished = StockItem::where('product_id', $product->id)->sole();
        $this->assertSame(['finished', 'pcs', $product->name], [$finished->kind, $finished->unit, $finished->name]);
    }

    public function test_stock_moves_keep_the_balance_and_never_go_negative(): void
    {
        $pet = $this->pet();
        Stock::move($pet, 'purchase_in', 500);
        Stock::move($pet, 'issue', 120);
        $this->assertSame(380.0, (float) $pet->fresh()->quantity);

        Stock::move($pet, 'adjust', 375);   // counted
        $this->assertSame(375.0, (float) $pet->fresh()->quantity);
        $this->assertSame([500.0, -120.0, -5.0], StockMovement::orderBy('id')->pluck('quantity')->map(fn ($q) => (float) $q)->all());

        $this->expectException(DomainException::class);
        Stock::move($pet, 'issue', 1000);
    }

    public function test_dropping_to_the_reorder_level_raises_one_purchase_request(): void
    {
        $pet = $this->pet();
        $pet->forceFill(['reorder_level' => 200, 'reorder_qty' => 1000])->save();
        Stock::move($pet, 'purchase_in', 300);

        Stock::move($pet, 'issue', 150);   // 150 left: low
        Stock::move($pet, 'issue', 20);    // still low: no second request
        $request = PurchaseRequest::sole();
        $this->assertSame(['low_stock', 'open', 1000.0], [$request->reason, $request->status, (float) $request->quantity]);

        // Everyone who looks after stock sees the warning.
        $this->get('/dashboard')->assertSee('1 item at or below the reorder level');
        $this->get('/inventory/items?low=1')->assertOk()->assertSee('PET Resin')->assertDontSee('HDPE Granules');
    }

    public function test_bulk_update_counts_stock_and_sets_reorder_levels(): void
    {
        $pet = $this->pet();
        $pp = StockItem::where('material', 'PP')->sole();
        Stock::move($pet, 'purchase_in', 100);

        $this->get('/inventory/items/bulk')->assertOk()->assertSee('Counted stock');
        $this->post('/inventory/items/bulk', ['moved_on' => today()->toDateString(), 'note' => 'Month end', 'rows' => [
            $pet->id => ['counted' => '96.5', 'reorder_level' => '50', 'reorder_qty' => '500'],
            $pp->id => ['counted' => '', 'reorder_level' => '25', 'reorder_qty' => '200'],   // 0 in stock, now low
        ]])->assertSessionHasNoErrors()->assertRedirect('/inventory/items');

        $this->assertSame([96.5, 50.0, 500.0], [(float) $pet->fresh()->quantity, (float) $pet->fresh()->reorder_level, (float) $pet->fresh()->reorder_qty]);
        $this->assertSame('Month end', StockMovement::where('type', 'adjust')->sole()->note);
        $this->assertSame([$pp->id], PurchaseRequest::pluck('stock_item_id')->all());
        $this->assertSame(200.0, (float) PurchaseRequest::sole()->quantity);
    }

    public function test_selected_items_go_to_purchase_in_bulk(): void
    {
        $hdpe = StockItem::where('material', 'HDPE')->sole();
        $hdpe->forceFill(['reorder_level' => 100, 'reorder_qty' => 400])->save();
        $finished = StockItem::forProduct($this->product());

        $this->post('/inventory/items/send-to-purchase', ['ids' => [$hdpe->id, $finished->id]])->assertSessionHas('success')->assertSessionHas('warning');
        $this->assertSame([$hdpe->id], PurchaseRequest::pluck('stock_item_id')->all());

        // Again: already with Purchase, so nothing new.
        $this->post('/inventory/items/send-to-purchase', ['ids' => [$hdpe->id]])->assertSessionHas('error');
        $this->assertSame(1, PurchaseRequest::count());
    }

    public function test_items_without_a_reorder_quantity_ask_how_much_to_buy(): void
    {
        $pet = $this->pet();   // no reorder level or quantity
        $hdpe = StockItem::where('material', 'HDPE')->sole();
        $hdpe->forceFill(['reorder_qty' => 400])->save();

        $this->post('/inventory/items/send-to-purchase', ['ids' => [$pet->id, $hdpe->id]])
            ->assertOk()->assertSee('How much to buy?')->assertSee('PET Resin')->assertSee('value="400"', false);
        $this->assertSame(0, PurchaseRequest::count());

        $this->post('/inventory/items/send-to-purchase', ['ids' => [$pet->id, $hdpe->id], 'qty' => [$pet->id => 750, $hdpe->id => 400]])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertEquals([$pet->id => 750.0, $hdpe->id => 400.0], PurchaseRequest::pluck('quantity', 'stock_item_id')->map(fn ($q) => (float) $q)->all());
    }

    public function test_purchase_orders_in_bulk_and_receives_into_stock(): void
    {
        $pet = $this->pet();
        $supplier = Ledger::create(['name' => 'Resin Co', 'ledger_group' => 'creditors', 'status' => 'active', 'opening_type' => 'cr']);
        $this->post('/purchase/requests', ['stock_item_id' => $pet->id, 'quantity' => 1000])->assertSessionHasNoErrors();
        $this->post('/purchase/requests', ['stock_item_id' => StockItem::where('material', 'PP')->value('id'), 'quantity' => 200]);
        [$a, $b] = PurchaseRequest::orderBy('id')->get()->all();

        $this->get('/purchase/requests')->assertOk()->assertSee($a->code)->assertSee('Mark ordered');
        $this->post('/purchase/requests/order', ['ids' => [$a->id, $b->id], 'supplier_ledger_id' => $supplier->id, 'expected_on' => '2026-12-10'])->assertSessionHas('success');
        $this->assertSame(['ordered', 'ordered'], PurchaseRequest::orderBy('id')->pluck('status')->all());

        $this->post("/purchase/requests/{$a->id}/receive", ['received_qty' => 600, 'received_on' => today()->toDateString(), 'reference' => 'GRN-1'])->assertSessionHas('success');
        $this->assertSame(['ordered', 600.0], [$a->fresh()->status, (float) $pet->fresh()->quantity]);
        $this->post("/purchase/requests/{$a->id}/receive", ['received_qty' => 400, 'received_on' => today()->toDateString()]);
        $this->assertSame(['received', 1000.0], [$a->fresh()->status, (float) $pet->fresh()->quantity]);
        $this->assertSame($a->id, StockMovement::where('type', 'purchase_in')->latest('id')->first()->purchase_request_id);
    }

    public function test_sales_order_checks_stock_and_asks_purchase_for_raw_material(): void
    {
        $product = $this->product();   // PET, 32 g
        Stock::move(StockItem::forProduct($product), 'production_in', 2000);
        Stock::move($this->pet(), 'purchase_in', 100);

        // 10,000 pieces: 2,000 from stock, 8,000 to make → 256 kg PET; 100 kg in stock → 156 kg short.
        $order = $this->order($product, 10000);
        $request = PurchaseRequest::sole();
        $this->assertSame(['sales_order', $order->id, 156.0, $this->pet()->id], [$request->reason, $request->sales_order_id, (float) $request->quantity, $request->stock_item_id]);
        $this->get("/orders/sales/{$order->id}")->assertOk()->assertSee('Stock check')->assertSee('Stock short')->assertSee($request->code);

        // A second order can't count on the same stock or the PET already on order for the first.
        $second = $this->order($product, 1000);   // 32 kg, none of it free
        $this->assertSame(32.0, (float) PurchaseRequest::where('sales_order_id', $second->id)->sole()->quantity);

        // Cancelling the first withdraws its request that nobody has ordered yet.
        $this->post("/orders/sales/{$order->id}/cancel", ['reason' => 'Customer backed out']);
        $this->assertSame('cancelled', $request->fresh()->status);
    }

    public function test_trading_products_are_bought_ready_made(): void
    {
        $product = $this->product(['mould_id' => null, 'business_type' => 'trading', 'material' => null, 'weight_grams' => null]);
        $finished = StockItem::forProduct($product);
        $this->assertTrue($finished->fresh()->isBought());
        Stock::move($finished, 'purchase_in', 300);

        // 1,000 pieces: 300 in stock, 700 to buy as the product itself (no raw material).
        $order = $this->order($product, 1000);
        $request = PurchaseRequest::sole();
        $this->assertSame([$finished->id, 700.0, 'sales_order'], [$request->stock_item_id, (float) $request->quantity, $request->reason]);
        $this->get("/orders/sales/{$order->id}")->assertOk()->assertSee('bought ready-made')->assertSee('Stock short');

        // Once ordered from a supplier, re-checking doesn't ask again.
        $request->forceFill(['status' => 'ordered'])->save();
        $this->post("/orders/sales/{$order->id}/stock-check")->assertSessionHas('success');
        $this->assertSame(1, PurchaseRequest::count());
    }

    public function test_re_check_raises_requests_for_an_older_order(): void
    {
        $product = $this->product();
        $order = $this->order($product, 1000);   // 32 kg PET, none in stock
        PurchaseRequest::query()->delete();      // as if made before stock was tracked

        $this->post("/orders/sales/{$order->id}/stock-check")->assertSessionHas('warning');
        $this->assertSame(32.0, (float) PurchaseRequest::where('sales_order_id', $order->id)->sole()->quantity);
    }

    public function test_enough_stock_means_no_request(): void
    {
        $product = $this->product();
        Stock::move($this->pet(), 'purchase_in', 1000);
        $order = $this->order($product, 10000);   // 320 kg of 1000

        $this->assertSame(0, PurchaseRequest::count());
        $this->get("/orders/sales/{$order->id}")->assertSee('Enough stock');
    }

    public function test_rights_are_enforced(): void
    {
        $clerk = User::factory()->create();
        $clerk->permissions()->create(['module' => 'inventory', 'can_show' => true, 'can_view' => true]);
        $this->actingAs($clerk);

        $this->get('/inventory/items')->assertOk();
        $this->get('/inventory/items/bulk')->assertForbidden();
        $this->post('/inventory/items/send-to-purchase', ['ids' => [1]])->assertForbidden();
        $this->get('/purchase/requests')->assertForbidden();
    }
}
