<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FollowUpProductsContactsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $user->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($user);
    }

    private function customer(): Customer
    {
        return Customer::create(['company_name' => 'Acme', 'phone' => '9000000001', 'status' => 'active']);
    }

    public function test_follow_up_products_can_be_added_edited_and_removed_with_images(): void
    {
        Storage::fake('public');
        $base = ['related_type' => 'customer', 'related_id' => $this->customer()->id, 'type' => 'call', 'purpose' => 'reorder', 'due_at' => now()->addDay()->format('Y-m-d H:i'), 'products_present' => 1];

        $this->get('/sales/followups/create')->assertOk()->assertSee('Add product');

        $this->post('/sales/followups', $base + ['products' => [
            ['name' => 'Oil bottle', 'quantity' => 500, 'image' => UploadedFile::fake()->image('a.jpg')],
            ['name' => 'Cap', 'note' => 'Blue'],
            ['name' => '', 'quantity' => ''],
        ]])->assertSessionHasNoErrors();

        $followUp = FollowUp::firstOrFail();
        [$bottle, $cap] = $followUp->items()->get()->all();
        $this->assertSame(2, $followUp->items()->count());
        Storage::disk('public')->assertExists($bottle->image_path);

        $this->get("/sales/followups/{$followUp->id}")->assertOk()->assertSee('Oil bottle')->assertSee($bottle->image_path);
        $this->get("/sales/followups/{$followUp->id}/edit")->assertOk()->assertSee('Remove current photo');
        $this->get('/sales/followups')->assertOk()->assertSee('+1 more');

        // Edit one, keep its photo; drop the other.
        $this->put("/sales/followups/{$followUp->id}", $base + ['products' => [['id' => $bottle->id, 'name' => 'Oil bottle 1 L']]])->assertSessionHasNoErrors();
        $this->assertSame(['Oil bottle 1 L'], $followUp->items()->pluck('name')->all());
        $this->assertSame($bottle->image_path, $bottle->fresh()->image_path);

        $this->delete("/sales/followups/{$followUp->id}");
        $this->assertDatabaseCount('follow_up_items', 0);
        Storage::disk('public')->assertMissing($bottle->image_path);
    }

    public function test_lead_saves_alternate_mobile_and_multiple_contacts(): void
    {
        $data = [
            'enquiry_date' => today()->format('Y-m-d'), 'company_name' => 'Acme', 'phone' => '9000000001', 'alt_phone' => '9000000002',
            'industry' => array_key_first(Lead::INDUSTRIES), 'source' => array_key_first(Lead::SOURCES), 'status' => 'new',
            'items' => [['product_type' => 'bottle', 'capacity_value' => 500, 'capacity_unit' => 'ml', 'material' => 'PET', 'closure' => array_key_first(\App\Models\LeadItem::CLOSURES), 'quantity' => 1000, 'qty_basis' => array_key_first(\App\Models\LeadItem::QTY_BASES)]],
            'contacts_present' => 1,
            'contacts' => [['role' => 'owner', 'name' => 'Asha', 'phone' => '9000000003'], ['role' => 'manager', 'name' => 'Vikram', 'phone' => '9000000004'], ['role' => 'owner', 'name' => '', 'phone' => '']],
        ];

        $this->post('/sales/leads', $data)->assertSessionHasNoErrors();
        $lead = Lead::firstOrFail();
        $this->assertSame('9000000002', $lead->alt_phone);
        $this->assertSame(['Asha', 'Vikram'], $lead->contacts()->pluck('name')->all());

        $this->get("/sales/leads/{$lead->id}")->assertOk()->assertSee('Vikram')->assertSee('9000000002');
        $this->get("/sales/leads/{$lead->id}/edit")->assertOk()->assertSee('9000000004');
        $this->get('/sales/leads?search=Vikram')->assertOk()->assertSee($lead->code);

        $this->put("/sales/leads/{$lead->id}", ['contacts' => []] + $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('lead_contacts', 0);

        $this->put("/sales/leads/{$lead->id}", ['contacts' => [['role' => 'owner', 'name' => 'Asha', 'phone' => '']]] + $data)->assertSessionHasErrors('contacts.0.phone');
    }

    public function test_customer_saves_alternate_mobile(): void
    {
        $this->post('/orders/customers', ['company_name' => 'Beta', 'phone' => '9000000005', 'alt_phone' => '9000000006', 'status' => 'active'])->assertSessionHasNoErrors();
        $customer = Customer::firstOrFail();
        $this->assertSame('9000000006', $customer->alt_phone);
        $this->get("/orders/customers/{$customer->id}")->assertOk()->assertSee('9000000006');
        $this->get('/orders/customers?search=9000000006')->assertOk()->assertSee('Beta');
    }
}
