<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ledger;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\TradeDocument;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The figures here are those of the company's own printed documents. */
class TradeDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['company.legal_name' => 'V.R Polymers', 'company.gstin' => '09AANFV0040J1Z1', 'company.state' => 'Uttar Pradesh']);
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($this->admin->fresh());
    }

    private function party(string $name, string $group, ?string $gstin = null, ?string $state = null): Ledger
    {
        return Ledger::create(['name' => $name, 'ledger_group' => $group, 'gstin' => $gstin, 'state' => $state, 'status' => 'active']);
    }

    private function payload(Ledger $party, array $items, array $extra = []): array
    {
        return $extra + ['number' => 'T-01', 'title' => 'Heading', 'doc_date' => '2026-10-14', 'party_ledger_id' => $party->id, 'is_interstate' => 0, 'round_off' => 1,
            'items' => array_map(fn ($i) => $i + ['unit' => 'pcs', 'gst_rate' => 18], $items)];
    }

    private function balance(Ledger|string $ledger): float
    {
        $id = $ledger instanceof Ledger ? $ledger->id : Ledger::where('system_key', $ledger)->value('id');

        return Ledger::whereKey($id)->withTotals()->sole()->closing();
    }

    public function test_credit_note_matches_the_printed_one_and_reduces_what_the_customer_owes(): void
    {
        $party = $this->party('Sample Foods Private Limited', 'debtors', '06AAAAA0000A1Z5', 'Haryana');

        $this->post('/documents/credit-notes', $this->payload($party, [['description' => 'PET CAN 84MM 40GM', 'detail' => 'JAR COMBO BLUE', 'hsn_code' => '39233090', 'amount' => 9504]],
            ['number' => 'VRP-CN-07', 'title' => 'Tax Invoice', 'is_interstate' => 1, 'details' => ['original_invoice' => 'DEBIT NOTE NO 3 dt. 28-Sep-26']]))->assertSessionHasNoErrors();

        $note = TradeDocument::sole();
        $this->assertSame(['9504.00', '1710.72', '0.28', '11215.00'], [$note->taxable_amount, $note->tax_amount, $note->round_off, $note->total]);
        $this->assertSame('11215.00', $note->voucher->amount);
        $this->assertSame(-11215.0, $this->balance($party));
        $this->assertSame(9504.0, $this->balance('sales'));
        $this->assertSame(1710.72, $this->balance('output_igst'));
        $this->assertSame(0.28, $this->balance('round_off'));

        $this->get($note->routeTo('print'))->assertOk()->assertSeeInOrder(['Tax Invoice', 'V.R Polymers', 'Haryana, Code : 06', 'VRP-CN-07', 'Output IGST 18%', 'Round Off', '11,215.00',
            'Eleven Thousand Two Hundred Fifteen INR Only', 'One Thousand Seven Hundred Ten INR and Seventy Two paise Only']);
        $this->assertSame('VRP-CN-08', TradeDocument::nextNumber('credit_note'));
    }

    public function test_debit_note_rounds_and_posts_and_is_changed_only_from_the_note(): void
    {
        $party = $this->party('Sample Retail', 'debtors', '09BBBBB0000B1Z5', 'Uttar Pradesh');
        $items = [['description' => 'VRP PET JAR 73MM 300 ML', 'quantity' => 5562, 'rate' => 1], ['description' => 'CAP 73 MM RED', 'amount' => 3110]];
        $this->post('/documents/debit-notes', $this->payload($party, $items))->assertSessionHasNoErrors();

        $note = TradeDocument::sole();
        $this->assertSame('10233.00', $note->total);
        $this->assertSame(10233.0, $this->balance($party));
        $this->get($note->routeTo('print'))->assertSee('5,562.000 PCS')->assertSee('780.48');

        $this->delete(route('accounts.vouchers.destroy', $note->voucher))->assertSessionHas('error');
        $this->get(route('accounts.vouchers.edit', $note->voucher))->assertRedirect();
        $this->get(route('accounts.vouchers.show', $note->voucher))->assertOk()->assertSee('Debit Note T-01');

        // A total rounded down: 100.30 → 100.
        $this->put($note->routeTo('update'), $this->payload($party, [['description' => 'Difference', 'amount' => 85]]))->assertSessionHasNoErrors();
        $this->assertSame(100.0, $this->balance($party));
        $this->assertSame(1, Voucher::count());

        $this->delete($note->routeTo('destroy'));
        $this->assertSame(0.0, $this->balance($party));
        $this->assertSame(0, Voucher::count());
    }

    public function test_debit_note_to_a_supplier_reverses_the_purchase(): void
    {
        $supplier = $this->party('R B Tools', 'creditors');
        $this->post('/documents/debit-notes', $this->payload($supplier, [['description' => 'Returned resin', 'amount' => 1000]]))->assertSessionHasNoErrors();

        $this->assertSame(1180.0, $this->balance($supplier));
        $this->assertSame(-1000.0, $this->balance('purchase'));
        $this->assertSame(-90.0, $this->balance('input_cgst'));
        $this->assertSame(0.0, $this->balance('sales'));
    }

    public function test_purchase_order_and_challan_print_without_touching_accounts(): void
    {
        $supplier = $this->party('R B TOOLS COMPONENT', 'creditors', null, 'Uttar Pradesh');
        $this->post('/documents/purchase-orders', $this->payload($supplier, [['description' => '4 CAVITY MOULD', 'due_on' => '2026-12-16', 'amount' => 180000]], ['number' => '14', 'is_interstate' => 1, 'title' => 'PURCHASE ORDER']))->assertSessionHasNoErrors();
        $this->get(TradeDocument::sole()->routeTo('print'))->assertSeeInOrder(['PURCHASE ORDER', 'Invoice To', 'Supplier (Bill from)', '16-Dec-26', 'I GST INPUT @ 18%', '32,400.00', '2,12,400.00', 'Two Lakh Twelve Thousand Four Hundred INR Only']);

        $this->post('/documents/delivery-challans', $this->payload($supplier, [['description' => 'MOLD', 'hsn_code' => '848071', 'quantity' => 2, 'unit' => 'set', 'rate' => 5000]]))->assertSessionHasNoErrors();
        $this->get(TradeDocument::latest('id')->first()->routeTo('print'))->assertSeeInOrder(['2 SET', '5,000.00', '11,800.00', 'Recd. in Good Condition']);

        $this->assertSame(0, Voucher::count());
    }

    public function test_tax_invoice_matches_the_printed_one(): void
    {
        $party = $this->party('Sample Naturals Private Limited', 'debtors', '09CCCCC0000C1Z5', 'Uttar Pradesh');
        $item = fn ($description, $hsn, $quantity, $unit, $rate, $detail) => ['description' => $description, 'hsn_code' => $hsn, 'quantity' => $quantity, 'unit' => $unit, 'rate' => $rate, 'detail' => $detail];
        $this->post('/accounts/vouchers', ['type' => 'sales', 'voucher_date' => '2026-12-15', 'reference' => 'VRP/26-27/N-1494', 'main_ledger_id' => $party->id, 'counter_ledger_id' => Ledger::system('sales')->id,
            'bill_for' => 'other', 'gst_rate' => 18, 'is_interstate' => 0, 'round_off' => 1, 'items' => [
                $item('Pet Can 83mm 40 Gram 800ml', '39233090', 3015, 'nos', 9.2, '67 PKT *45 PCS'),
                $item('83 MM PET CAP', '39235010', 3000, 'pcs', 3.8, '6 BG *500PCS'),
                $item('EASY OPEN', '39233090', 1000, 'pcs', 3.5, '1 BOX 1000 PCS'),
            ]])->assertSessionHasNoErrors();

        $bill = Voucher::sole();
        $this->assertSame(['50313.00', '0.16'], [$bill->amount, $bill->round_off]);
        $this->assertSame(50313.0, $this->balance($party));

        $this->put("/print/invoice/{$bill->id}/details", ['details' => ['irn' => 'nope']])->assertSessionHasErrors('details.irn');
        $this->put("/print/invoice/{$bill->id}/details", ['details' => ['irn' => str_repeat('a1', 32), 'eway_bill_no' => '400000000001', 'vehicle_number' => 'UP00XX0000']])->assertSessionHasNoErrors();
        $this->assertSame('50313.00', $bill->fresh()->amount);

        $this->get("/print/invoice/{$bill->id}")->assertOk()->assertSeeInOrder(['ORIGINAL FOR RECIPIENT', '3,015 nos', '10.86', '27,738.00', '3,000.000 PCS', '4.48', '42,638.00', '3,837.42', '0.16', '50,313.00',
            '31,238.00', '2,811.42', '5,622.84', '7,674.84', 'Seven Thousand Six Hundred Seventy Four INR and Eighty Four paise Only', '400000000001', 'DUPLICATE FOR TRANSPORTER', 'TRIPLICATE FOR SUPPLIER']);

        $this->get("/documents/credit-notes/create?bill={$bill->id}")->assertOk()->assertSee('VRP/26-27/N-1494 dt. 15-Dec-26');
    }

    public function test_sales_order_prints_in_the_same_format(): void
    {
        $customer = Customer::create(['company_name' => 'Sample Chem Services', 'phone' => '9999999999', 'state' => 'Uttar Pradesh', 'gstin' => '09DDDDD0000D1Z5', 'status' => 'active']);
        $product = Product::forceCreate(['code' => 'PRD-T', 'name' => 'PET JAR 38MM', 'product_type' => 'jar', 'unit' => 'pcs', 'hsn_code' => '39233090', 'status' => 'active']);
        $order = SalesOrder::create(['customer_id' => $customer->id, 'order_date' => '2026-11-29', 'gst_percent' => 18]);
        $order->items()->create(['product_id' => $product->id, 'quantity' => 1000, 'unit' => 'pcs', 'rate' => 5]);
        $order->recalculate();

        $this->put("/print/sales-order/{$order->id}/details", ['details' => ['terms_of_delivery' => '100% Advance Before Delivery']])->assertSessionHasNoErrors();
        $this->get("/print/sales-order/{$order->id}")->assertOk()->assertSeeInOrder(['SALES ORDER', '100% Advance Before Delivery', '29-Nov-26', '1,000.000 PCS', '5,900.00', 'Five Thousand Nine Hundred INR Only']);
    }

    public function test_rights_are_separate_for_each_document(): void
    {
        $party = $this->party('Acme', 'debtors');
        $this->post('/documents/delivery-challans', $this->payload($party, [['description' => 'Mould', 'amount' => 10]]));
        $challan = TradeDocument::sole();

        $user = User::factory()->create();
        $user->permissions()->create(['module' => 'credit_notes', 'can_show' => true, 'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => true]);
        $this->actingAs($user);

        $this->get('/documents/credit-notes')->assertOk();
        $this->get('/documents/credit-notes/create')->assertOk();
        $this->get('/documents/delivery-challans')->assertForbidden();
        $this->get("/documents/credit-notes/{$challan->id}/print")->assertNotFound();
        $this->post('/list-actions/credit-notes/bulk', ['ids' => [$challan->id], 'action' => 'delete']);
        $this->delete("/documents/credit-notes/{$challan->id}")->assertForbidden();
        $this->assertModelExists($challan);
    }
}
