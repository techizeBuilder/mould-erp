<?php

namespace Tests\Feature;

use App\Mail\CollectionOtpMail;
use App\Models\CollectionOtp;
use App\Models\Employee;
use App\Models\Ledger;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CollectionOtpTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $collector;

    protected Ledger $customer;

    protected Voucher $bill;

    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($this->admin);
        Mail::fake();

        $this->customer = Ledger::create(['name' => 'Techize', 'ledger_group' => 'debtors', 'status' => 'active', 'opening_type' => 'dr']);
        $this->post('/accounts/vouchers', [
            'type' => 'sales', 'voucher_date' => '2026-11-01', 'bill_for' => 'other', 'reference' => 'INV-7',
            'main_ledger_id' => $this->customer->id, 'counter_ledger_id' => Ledger::system('sales')->id, 'gst_rate' => 0, 'is_interstate' => 0,
            'items' => [['description' => 'Bottles', 'quantity' => 1, 'unit' => 'nos', 'rate' => 95000]],
        ])->assertSessionHasNoErrors();
        $this->bill = Voucher::sole();

        // A field employee with an ordinary login: no Accounts rights at all.
        $this->collector = User::factory()->create(['name' => 'Ramesh Login']);
        $this->employee = Employee::forceCreate(['code' => 'EMP-0001', 'user_id' => $this->collector->id, 'name' => 'Ramesh Kumar', 'designation' => 'Collection Executive',
            'phone' => '9876500000', 'joining_date' => '2026-01-01', 'status' => 'active']);
    }

    /** The office sends an OTP; returns the collection and the code that was mailed. */
    protected function send(array $extra = []): array
    {
        $this->actingAs($this->admin)
            ->post('/accounts/collections', $extra + ['bill_id' => $this->bill->id, 'employee_id' => $this->employee->id, 'email' => 'accounts@techize.test', 'amount' => 95000])
            ->assertSessionHasNoErrors()->assertRedirect();

        $code = null;
        Mail::assertSent(CollectionOtpMail::class, function (CollectionOtpMail $mail) use (&$code) {
            $code = $mail->code;

            return $mail->hasTo('accounts@techize.test');
        });

        return [CollectionOtp::latest('id')->first(), $code];
    }

    public function test_receipt_page_offers_send_otp_only_for_employees_with_a_login(): void
    {
        Employee::forceCreate(['code' => 'EMP-0002', 'name' => 'Suresh NoLogin', 'joining_date' => '2026-01-01', 'status' => 'active']);

        $this->get('/accounts/vouchers/create?type=receipt')->assertOk()->assertSee('Send OTP')
            ->assertSee('Ramesh Kumar (EMP-0001)', false)->assertSee('Suresh NoLogin (EMP-0002) – no ERP login', false);
        $this->post('/accounts/collections', ['bill_id' => $this->bill->id, 'employee_id' => Employee::where('code', 'EMP-0002')->value('id'), 'email' => 'a@b.test', 'amount' => 10])
            ->assertSessionHasErrors('employee_id');
    }

    public function test_mail_tells_the_customer_the_employee_and_code(): void
    {
        [$collection, $code] = $this->send();

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $html = (new CollectionOtpMail($collection, $code))->render();
        $this->assertStringContainsString('Ramesh Kumar', $html);
        $this->assertStringContainsString($code, $html);
        $this->assertStringContainsString('95,000.00', $html);
        $this->assertSame('accounts@techize.test', $this->customer->fresh()->email);
    }

    public function test_send_needs_an_employee_an_email_and_no_more_than_is_due(): void
    {
        $base = ['bill_id' => $this->bill->id, 'employee_id' => $this->employee->id, 'email' => 'a@b.test', 'amount' => 100];
        $this->post('/accounts/collections', ['employee_id' => ''] + $base)->assertSessionHasErrors('employee_id');
        $this->post('/accounts/collections', ['email' => 'nope'] + $base)->assertSessionHasErrors('email');
        $this->post('/accounts/collections', ['amount' => 95001] + $base)->assertSessionHasErrors('amount');
        Mail::assertNothingSent();
    }

    public function test_office_can_only_track_and_cannot_verify(): void
    {
        [$collection, $code] = $this->send();

        $this->get("/accounts/collections/{$collection->id}")->assertOk()->assertSee('Waiting for Ramesh Kumar')->assertDontSee('name="code"', false);
        // The verify screen belongs to the assigned employee only — not the admin, not another employee.
        $this->get("/my-collections/{$collection->id}")->assertForbidden();
        $this->post("/my-collections/{$collection->id}/verify", ['code' => $code])->assertForbidden();

        $other = User::factory()->create();
        Employee::forceCreate(['code' => 'EMP-0003', 'user_id' => $other->id, 'name' => 'Other', 'joining_date' => '2026-01-01', 'status' => 'active']);
        $this->actingAs($other)->post("/my-collections/{$collection->id}/verify", ['code' => $code])->assertForbidden();
        $this->assertNull($collection->fresh()->verified_at);
    }

    public function test_employee_verifies_in_their_login_and_records_the_payment(): void
    {
        [$collection, $code] = $this->send();

        $this->actingAs($this->collector);
        $this->get('/dashboard')->assertSee('My Collections');
        $this->get('/my-collections')->assertOk()->assertSee('Techize')->assertSee('Enter OTP');
        $this->get("/my-collections/{$collection->id}")->assertOk()->assertSee('Code the customer reads out');

        $this->post("/my-collections/{$collection->id}/verify", ['code' => $code])->assertRedirect();
        $this->get("/my-collections/{$collection->id}")->assertSee('is authorised to collect')->assertSee('Ramesh Kumar')->assertSee('Confirm payment received');

        $bank = Ledger::where('ledger_group', 'bank')->first() ?? Ledger::create(['name' => 'HDFC', 'ledger_group' => 'bank', 'status' => 'active', 'opening_type' => 'dr']);
        $this->post("/my-collections/{$collection->id}/receive", ['payment_mode' => 'upi', 'ledger_id' => $bank->id])->assertSessionHasErrors('reference');
        $this->post("/my-collections/{$collection->id}/receive", ['payment_mode' => 'upi', 'ledger_id' => $bank->id, 'reference' => 'UTR123'])->assertSessionHasNoErrors();

        $receipt = Voucher::where('type', 'receipt')->sole();
        $this->assertSame([95000.0, 'upi', 'UTR123', $this->collector->id], [(float) $receipt->amount, $receipt->payment_mode, $receipt->reference, $receipt->created_by]);
        $this->assertSame([$bank->id, $this->customer->id], [$receipt->main_ledger_id, $receipt->counter_ledger_id]);
        $this->assertStringContainsString('Collected by Ramesh Kumar', $receipt->narration);
        $this->assertSame('collected', $collection->fresh()->status());

        // Can't be recorded twice, and the bill is no longer due.
        $this->post("/my-collections/{$collection->id}/receive", ['payment_mode' => 'cash', 'ledger_id' => Ledger::system('cash')->id])->assertSessionHas('error');
        $this->assertSame(1, Voucher::where('type', 'receipt')->count());
        $this->assertCount(0, \App\Support\BillsDue::unpaidBills('sales'));
    }

    public function test_payment_cannot_be_confirmed_before_verification(): void
    {
        [$collection] = $this->send();

        $this->actingAs($this->collector)->post("/my-collections/{$collection->id}/receive", ['payment_mode' => 'cash', 'ledger_id' => Ledger::system('cash')->id])->assertSessionHas('error');
        $this->assertSame(0, Voucher::where('type', 'receipt')->count());
    }

    public function test_wrong_codes_lock_after_five_tries(): void
    {
        [$collection, $code] = $this->send();
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->actingAs($this->collector);

        for ($i = 0; $i < CollectionOtp::MAX_ATTEMPTS; $i++) {
            $this->post("/my-collections/{$collection->id}/verify", ['code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->assertSame('locked', $collection->fresh()->status());
        $this->post("/my-collections/{$collection->id}/verify", ['code' => $code])->assertSessionHas('error');
        $this->assertNull($collection->fresh()->verified_at);
    }

    public function test_expired_code_cannot_be_used_and_resending_replaces_the_old_one(): void
    {
        [$first, $code] = $this->send();
        $this->travel(CollectionOtp::VALID_HOURS + 1)->hours();
        $this->actingAs($this->collector)->post("/my-collections/{$first->id}/verify", ['code' => $code])->assertSessionHas('error');
        $this->assertSame('expired', $first->fresh()->status());

        [$second] = $this->send();
        [$third] = $this->send();
        $this->assertSame('cancelled', $second->fresh()->status());
        $this->assertSame('sent', $third->fresh()->status());
    }

    public function test_employee_form_links_a_login(): void
    {
        $this->get("/hr/employees/{$this->employee->id}/edit")->assertOk()->assertSee('ERP login')->assertSee('Ramesh Login');
    }
}
