<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ledger;
use App\Models\Mould;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Voucher;
use App\Support\BillsDue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillItemsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($user);
    }

    protected function product(array $extra = []): Product
    {
        $mould = Mould::create(['mould_type' => 'blow', 'capacity_ml' => 1000 + Product::count(), 'shape' => 'round', 'cavities' => 2, 'status' => 'active']);

        return Product::create($extra + [
            'bill_name' => '1 L Bottle', 'owner_type' => 'company', 'product_type' => 'bottle', 'business_type' => 'manufacturing',
            'mould_id' => $mould->id, 'material' => 'PET', 'weight_grams' => 32, 'unit' => 'pcs', 'hsn_code' => '39233090', 'status' => 'active',
        ]);
    }

    protected function sale(array $extra = []): array
    {
        return $extra + [
            'type' => 'sales', 'voucher_date' => '2026-11-01', 'bill_for' => 'other',
            'main_ledger_id' => Ledger::create(['name' => 'Asha '.uniqid(), 'ledger_group' => 'debtors', 'status' => 'active', 'opening_type' => 'dr'])->id,
            'counter_ledger_id' => Ledger::system('sales')->id, 'gst_rate' => 18, 'is_interstate' => 0,
            'items' => [['description' => 'Goods', 'quantity' => 1, 'unit' => 'nos', 'rate' => 100]],
        ];
    }

    public function test_bill_for_is_required(): void
    {
        $this->post('/accounts/vouchers', ['bill_for' => ''] + $this->sale())->assertSessionHasErrors('bill_for');
        $this->post('/accounts/vouchers', ['bill_for' => 'raw_material'] + $this->sale())->assertSessionHasErrors('bill_for'); // a purchase option
        $this->assertSame(0, Voucher::count());
    }

    public function test_products_bill_needs_at_least_one_product(): void
    {
        $this->post('/accounts/vouchers', ['bill_for' => 'products'] + $this->sale())->assertSessionHasErrors('items');

        $product = $this->product();
        $this->post('/accounts/vouchers', $this->sale(['bill_for' => 'products', 'items' => [
            ['product_id' => $product->id, 'description' => '1 L Bottle', 'quantity' => 1000, 'unit' => 'pcs', 'rate' => 4.5],
            ['product_id' => $product->id, 'description' => '1 L Bottle (green)', 'quantity' => 500, 'unit' => 'pcs', 'rate' => 5, 'hsn_code' => '3923'],
        ]]))->assertSessionHasNoErrors();

        $bill = Voucher::with('items')->sole();
        $this->assertSame('products', $bill->bill_for);
        $this->assertSame(7000.0, (float) $bill->taxable_amount);       // 4,500 + 2,500
        $this->assertSame(8260.0, (float) $bill->amount);                // + 18% GST
        $this->assertSame([$product->code, $product->code], $bill->items->pluck('product_code')->all());
        $this->assertSame(['39233090', '3923'], $bill->items->pluck('hsn_code')->all()); // product's HSN unless one is typed
    }

    public function test_bill_must_come_to_more_than_zero(): void
    {
        $this->post('/accounts/vouchers', $this->sale(['items' => [['description' => 'Free sample', 'quantity' => 1, 'unit' => 'nos', 'rate' => 0]]]))
            ->assertSessionHasErrors('items');
    }

    public function test_product_search_finds_active_products_with_their_bill_details(): void
    {
        $product = $this->product();
        $this->product(['bill_name' => 'Old Jar', 'status' => 'inactive']);

        $this->getJson('/accounts/vouchers/product-search?q=Bottle')->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.id', $product->id)->assertJsonPath('0.hsn_code', '39233090')->assertJsonPath('0.unit', 'pcs');
        $this->getJson('/accounts/vouchers/product-search?q=Old')->assertJsonCount(0);
    }

    public function test_approved_orders_are_suggested_until_fully_billed(): void
    {
        $customer = Customer::create(['company_name' => 'Asha Oils', 'phone' => '9000000001', 'status' => 'active']);
        $product = $this->product();
        $this->post('/orders/sales', [
            'customer_id' => $customer->id, 'order_date' => '2026-11-01', 'price_basis' => 'ex_works', 'gst_percent' => 18,
            'discount_percent' => 10, 'freight_amount' => 500,
            'items' => [['product_id' => $product->id, 'quantity' => 1000, 'unit' => 'pcs', 'rate' => 5]],
        ])->assertSessionHasNoErrors();
        $order = SalesOrder::sole();
        $this->assertCount(0, BillsDue::ordersToBill()); // still a draft

        $order->submit(null);
        $order->approve(null);
        $this->assertSame([$order->id], BillsDue::ordersToBill()->pluck('order.id')->all());

        // Picking it fills the bill with the customer, discounted rate and freight.
        $this->get('/accounts/vouchers/create?type=sales')->assertOk()->assertSee('Orders waiting for a bill')->assertSee($order->code);
        $this->get("/accounts/vouchers/create?type=sales&sales_order={$order->id}")->assertOk()
            ->assertSee('value="4.5"', false)->assertSee('Freight')->assertSee('Against sales order');

        $this->post('/accounts/vouchers', [
            'type' => 'sales', 'voucher_date' => '2026-11-02', 'bill_for' => 'products', 'sales_order_id' => $order->id,
            'main_ledger_id' => $customer->ledger->id, 'counter_ledger_id' => Ledger::system('sales')->id, 'gst_rate' => 18, 'is_interstate' => 0,
            'items' => [
                ['product_id' => $product->id, 'description' => '1 L Bottle', 'quantity' => 1000, 'unit' => 'pcs', 'rate' => 4.5],
                ['description' => 'Freight', 'quantity' => 1, 'unit' => 'nos', 'rate' => 500],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame((float) $order->fresh()->total, (float) Voucher::sole()->amount);
        $this->assertCount(0, BillsDue::ordersToBill());
    }

    public function test_unpaid_bills_are_settled_oldest_first(): void
    {
        $sale = $this->sale(['gst_rate' => 0]);
        $party = $sale['main_ledger_id'];
        $this->post('/accounts/vouchers', ['voucher_date' => '2026-10-01', 'reference' => 'A'] + $sale)->assertSessionHasNoErrors();
        $this->post('/accounts/vouchers', ['voucher_date' => '2026-10-05', 'reference' => 'B', 'items' => [['description' => 'More', 'quantity' => 2, 'unit' => 'nos', 'rate' => 100]]] + $sale);
        [$first, $second] = Voucher::orderBy('id')->get()->all();

        $this->assertSame([100.0, 200.0], BillsDue::unpaidBills('sales')->pluck('due')->all());

        // 150 received: clears the first bill and half of the second.
        $this->post('/accounts/vouchers', ['type' => 'receipt', 'voucher_date' => '2026-10-10', 'main_ledger_id' => Ledger::system('cash')->id, 'counter_ledger_id' => $party, 'amount' => 150]);
        $due = BillsDue::unpaidBills('sales');
        $this->assertSame([$second->id], $due->pluck('bill.id')->all());
        $this->assertSame(150.0, $due[0]['due']);

        // Picking it on a new receipt fills the party and the amount due.
        $this->get('/accounts/vouchers/create?type=receipt')->assertOk()->assertSee('Money due from customers')->assertSee($second->code);
        $this->get("/accounts/vouchers/create?type=receipt&against={$second->id}")->assertOk()->assertSee('value="150"', false)->assertSee('Against bill B');
        $this->get("/accounts/vouchers/create?type=receipt&against={$first->id}")->assertNotFound();
    }

    public function test_purchase_bills_due_are_offered_on_money_paid(): void
    {
        $supplier = Ledger::create(['name' => 'Resin Co', 'ledger_group' => 'creditors', 'status' => 'active', 'opening_type' => 'cr']);
        $this->post('/accounts/vouchers', [
            'type' => 'purchase', 'voucher_date' => '2026-11-01', 'bill_for' => 'raw_material', 'reference' => 'RC-9',
            'main_ledger_id' => $supplier->id, 'counter_ledger_id' => Ledger::system('purchase')->id, 'gst_rate' => 18, 'is_interstate' => 0,
            'items' => [['description' => 'PET resin', 'quantity' => 25, 'unit' => 'kg', 'rate' => 120]],
        ])->assertSessionHasNoErrors();

        $bill = Voucher::sole();
        $this->assertSame(3540.0, (float) $bill->amount);
        $this->get('/accounts/vouchers/create?type=payment')->assertOk()->assertSee('Bills due to suppliers')->assertSee('RC-9');
        $this->get("/accounts/vouchers/{$bill->id}")->assertOk()->assertSee('Raw material')->assertSee('PET resin');
        $this->get("/accounts/vouchers/{$bill->id}/edit")->assertOk()->assertSee('PET resin');
    }
}
