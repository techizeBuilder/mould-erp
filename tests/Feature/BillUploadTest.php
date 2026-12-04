<?php

namespace Tests\Feature;

use App\Models\BillUpload;
use App\Models\Ledger;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BillUploadTest extends TestCase
{
    use RefreshDatabase;

    protected User $gateman;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_super_admin' => true])->save();

        // Only "Upload Bill": show + create.
        $this->gateman = User::factory()->create(['name' => 'Gate Guard']);
        $this->gateman->permissions()->create(['module' => 'bill_upload', 'can_show' => true, 'can_create' => true]);
    }

    protected function upload(string $direction = 'payable', array $extra = []): BillUpload
    {
        $this->actingAs($this->gateman)->post('/upload-bill', $extra + [
            'direction' => $direction, 'photo' => UploadedFile::fake()->image('bill.jpg', 800, 1200), 'party_name' => 'Resin Co', 'amount' => 1180,
        ])->assertSessionHasNoErrors()->assertRedirect('/upload-bill');

        return BillUpload::latest('id')->first();
    }

    public function test_gateman_lands_on_upload_and_can_reach_nothing_else(): void
    {
        $this->actingAs($this->gateman);
        $this->get('/dashboard')->assertRedirect('/upload-bill');
        $this->get('/upload-bill')->assertOk()->assertSee('Upload a bill');

        foreach (['/accounts/vouchers', '/accounts/bills/payable', '/accounts/trial-balance', '/accounts/ledgers', '/hr/employees', '/masters/products'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_upload_stores_photo_time_and_uploader(): void
    {
        $this->travelTo(now()->setDateTime(2026, 12, 1, 14, 35));
        $upload = $this->upload();

        Storage::disk('local')->assertExists($upload->file_path);
        $this->assertSame(['payable', 'new', $this->gateman->id, 'Resin Co', 1180.0], [$upload->direction, $upload->status, $upload->uploaded_by, $upload->party_name, (float) $upload->amount]);
        $this->assertSame('2026-12-01 14:35', $upload->uploaded_at->format('Y-m-d H:i'));
        $this->get('/upload-bill')->assertSee('01 Dec 2026, 02:35 PM');
    }

    public function test_upload_needs_a_photo_and_a_side(): void
    {
        $this->actingAs($this->gateman);
        $this->post('/upload-bill', ['direction' => 'payable'])->assertSessionHasErrors('photo');
        $this->post('/upload-bill', ['photo' => UploadedFile::fake()->image('b.jpg')])->assertSessionHasErrors('direction');
        $this->post('/upload-bill', ['direction' => 'payable', 'photo' => UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('photo');
        $this->post('/upload-bill', ['direction' => 'payable', 'photo' => UploadedFile::fake()->create('bill.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
        $this->get('/upload-bill')->assertSee('capture="environment"', false)->assertSee('accept="image/*"', false)->assertSee('Open camera');
        $this->assertSame(0, BillUpload::count());
    }

    public function test_photo_is_private(): void
    {
        $upload = $this->upload();
        $this->get("/bill-uploads/{$upload->id}/photo")->assertOk(); // the gateman's own

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get("/bill-uploads/{$upload->id}/photo")->assertForbidden();
        $this->actingAs($this->admin)->get("/bill-uploads/{$upload->id}/photo")->assertOk();
    }

    public function test_cards_link_to_the_list_where_status_can_be_changed(): void
    {
        $payable = $this->upload('payable');
        $receivable = $this->upload('receivable', ['party_name' => 'Techize']);
        $this->actingAs($this->admin);

        $this->get('/accounts/trial-balance')->assertOk()->assertSee('/accounts/bills/payable', false)->assertSee('1 new bill');
        $this->get('/accounts/bills/payable')->assertOk()->assertSee('Resin Co')->assertDontSee('Techize');
        $this->get('/accounts/bills/receivable')->assertOk()->assertSee('Techize');

        $this->post("/accounts/bill-uploads/{$payable->id}/status", ['status' => 'checked'])->assertSessionHasNoErrors();
        $this->assertSame('checked', $payable->fresh()->status);

        $this->put("/accounts/bill-uploads/{$receivable->id}", ['direction' => 'receivable', 'status' => 'rejected'])->assertSessionHasErrors('review_note');
        $this->put("/accounts/bill-uploads/{$receivable->id}", ['direction' => 'receivable', 'status' => 'rejected', 'review_note' => 'Duplicate', 'bill_number' => 'X-1'])->assertSessionHasNoErrors();
        $this->assertSame(['rejected', 'X-1', $this->admin->id], [$receivable->fresh()->status, $receivable->fresh()->bill_number, $receivable->fresh()->reviewed_by]);
    }

    public function test_entering_in_books_links_the_bill_and_marks_it_entered(): void
    {
        $upload = $this->upload('payable', ['bill_number' => 'RC-55']);
        $supplier = Ledger::create(['name' => 'Resin Co', 'ledger_group' => 'creditors', 'status' => 'active', 'opening_type' => 'cr']);
        $this->actingAs($this->admin);

        $this->get("/accounts/vouchers/create?type=purchase&upload={$upload->id}")->assertOk()
            ->assertSee('Bill photo #'.$upload->id)->assertSee('name="bill_upload_id"', false)->assertSee('value="RC-55"', false);
        $this->get("/accounts/vouchers/create?type=sales&upload={$upload->id}")->assertNotFound(); // wrong side

        $this->post('/accounts/vouchers', [
            'type' => 'purchase', 'voucher_date' => '2026-12-01', 'bill_for' => 'raw_material', 'reference' => 'RC-55', 'bill_upload_id' => $upload->id,
            'main_ledger_id' => $supplier->id, 'counter_ledger_id' => Ledger::system('purchase')->id, 'gst_rate' => 18, 'is_interstate' => 0,
            'items' => [['description' => 'PET resin', 'quantity' => 10, 'unit' => 'kg', 'rate' => 100]],
        ])->assertSessionHasNoErrors();

        $bill = Voucher::sole();
        $upload->refresh();
        $this->assertSame(['entered', $bill->id, $supplier->id, 1180.0], [$upload->status, $upload->voucher_id, $upload->ledger_id, (float) $upload->amount]);
        $this->get("/accounts/vouchers/{$bill->id}")->assertSee('View photo');
        $this->get('/accounts/bills/payable')->assertSee($bill->code); // now among bills to pay

        // Deleting the bill puts the photo back on the to-do list.
        $this->delete("/accounts/vouchers/{$bill->id}");
        $this->assertSame(['checked', null], [$upload->fresh()->status, $upload->fresh()->voucher_id]);
    }
}
