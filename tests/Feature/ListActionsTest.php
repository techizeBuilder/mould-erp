<?php

namespace Tests\Feature;

use App\Models\Designation;
use App\Models\Neck;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListActionsTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_super_admin' => true])->save();

        return $user;
    }

    private function shift(string $name): Shift
    {
        return Shift::create(['name' => $name, 'start_time' => '08:00', 'end_time' => '20:00', 'is_active' => true]);
    }

    public function test_row_status_bulk_status_and_bulk_delete(): void
    {
        $this->actingAs($this->superAdmin());
        [$a, $b] = [$this->shift('Day'), $this->shift('Night')];

        $this->get('/hr/shifts')->assertOk()->assertSee('Delete selected')->assertSee("list-actions/shifts/{$a->id}/status", false);

        $this->patch("/list-actions/shifts/{$a->id}/status", ['status' => 'inactive'])->assertSessionHas('success');
        $this->assertFalse($a->fresh()->is_active);

        $this->post('/list-actions/shifts/bulk', ['ids' => [$a->id, $b->id], 'action' => 'status', 'status' => 'active'])->assertSessionHas('success');
        $this->assertTrue($a->fresh()->is_active);

        $this->post('/list-actions/shifts/bulk', ['ids' => [$a->id, $b->id], 'action' => 'delete'])->assertSessionHas('success', '2 records deleted.');
        $this->assertDatabaseCount('shifts', 0);
    }

    public function test_bulk_delete_keeps_records_the_module_refuses_to_delete(): void
    {
        $this->actingAs($this->superAdmin());
        $used = $this->shift('Day');
        $free = $this->shift('Night');
        \App\Models\Employee::forceCreate(['code' => 'EMP-1', 'name' => 'Ravi', 'shift_id' => $used->id, 'joining_date' => '2026-01-01']);

        $this->post('/list-actions/shifts/bulk', ['ids' => [$used->id, $free->id], 'action' => 'delete'])
            ->assertSessionHas('success', '1 record deleted.')->assertSessionHas('error');
        $this->assertDatabaseHas('shifts', ['id' => $used->id]);
        $this->assertDatabaseMissing('shifts', ['id' => $free->id]);
    }

    public function test_rights_are_checked_per_list(): void
    {
        $designation = Designation::create(['name' => 'Helper']);
        $this->actingAs(User::factory()->create(['designation_id' => $designation->id]));
        $shift = $this->shift('Day');

        $this->patch("/list-actions/shifts/{$shift->id}/status", ['status' => 'inactive'])->assertForbidden();
        $this->post('/list-actions/shifts/bulk', ['ids' => [$shift->id], 'action' => 'delete'])->assertForbidden();
        $this->post('/list-actions/users/bulk', ['ids' => [1], 'action' => 'delete'])->assertForbidden();
        $this->post('/list-actions/nothing/bulk', ['ids' => [1], 'action' => 'delete'])->assertNotFound();
        $this->assertDatabaseHas('shifts', ['id' => $shift->id, 'is_active' => true]);
    }

    public function test_every_list_page_renders(): void
    {
        $this->actingAs($this->superAdmin());

        foreach (['masters/necks', 'masters/moulds', 'masters/products', 'masters/machines', 'sales/leads', 'sales/quotations', 'sales/followups',
            'sales/retention', 'orders/customers', 'orders/sales', 'accounts/ledgers', 'accounts/vouchers', 'accounts/bills/payable', 'hr/employees',
            'hr/payroll', 'hr/shifts', 'admin/users', 'inventory/items', 'purchase/requests'] as $page) {
            $this->get("/{$page}")->assertOk();
        }
    }
}
