<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosAccessTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPos(bool $create): User
    {
        $user = User::factory()->create();
        $user->permissions()->create(['module' => 'pos', 'can_show' => true, 'can_view' => true, 'can_create' => $create]);

        return $user;
    }

    public function test_pos_menu_link_opens_the_bills_list_without_the_create_right(): void
    {
        $this->actingAs($this->userWithPos(false));

        $this->get('/pos')->assertRedirect('/pos/bills');
        $this->get('/pos/bills')->assertOk();
        $this->post('/pos', [])->assertForbidden();
    }

    public function test_pos_opens_the_billing_screen_with_the_create_right(): void
    {
        $this->actingAs($this->userWithPos(true))->get('/pos')->assertOk();
    }

    public function test_pos_stays_closed_without_access(): void
    {
        $this->actingAs(User::factory()->create())->get('/pos')->assertForbidden();
    }
}
