<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegacyOrderNumberTest extends TestCase
{
    use RefreshDatabase;

    private function order(User $partner, ?string $number = null): Order
    {
        return Order::create([
            'user_id' => $partner->id, 'name' => 'Régi Partner Kft.', 'email' => $partner->email,
            'address' => 'Régi út 1.', 'total' => 1000, 'status' => 'kiszállítva', 'order_number' => $number,
        ]);
    }

    public function test_old_orders_show_the_number_partners_knew(): void
    {
        $partner = User::factory()->create();
        $legacy = $this->order($partner);
        $new = $this->order($partner, 'EBR-20261214-000001');

        $this->assertSame('EBR-2025-'.$legacy->id, $legacy->displayNumber());
        $this->assertSame('EBR-20261214-000001', $new->displayNumber());
    }

    public function test_old_numbers_resolve_to_ids(): void
    {
        $this->assertSame(4596, Order::legacyIdFromNumber('EBR-2025-4596'));
        $this->assertSame(4596, Order::legacyIdFromNumber(' ebr-legacy-4596 '));
        $this->assertNull(Order::legacyIdFromNumber('EBR-20261214-000001'));
        $this->assertNull(Order::legacyIdFromNumber('4596'));
    }

    public function test_partner_order_list_shows_old_format(): void
    {
        $this->withoutVite();
        $partner = User::factory()->create(['account_status' => 'active']);
        $legacy = $this->order($partner);

        $this->actingAs($partner)->get(route('account.orders'))->assertOk()
            ->assertSee('EBR-2025-'.$legacy->id)
            ->assertDontSee('EBR-LEGACY-');
    }

    public function test_admin_search_finds_old_orders_by_both_old_formats(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['is_admin' => true]);
        $partner = User::factory()->create(['account_status' => 'active']);
        $legacy = $this->order($partner);
        $other = $this->order($partner);

        foreach (['EBR-2025-'.$legacy->id, 'EBR-LEGACY-'.$legacy->id] as $search) {
            $this->actingAs($admin)->get(route('adminpanel.orders', ['search' => $search]))->assertOk()
                ->assertSee('EBR-2025-'.$legacy->id)
                ->assertDontSee('EBR-2025-'.$other->id);
        }
    }
}
