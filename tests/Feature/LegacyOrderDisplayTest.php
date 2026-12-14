<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Order;
use App\Models\Products;
use App\Models\User;
use App\Models\product_unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Production data: 4574 orders keep only the legacy `total`; 7106 old items
 * have no stored unit_price and 60 of them point to deleted products.
 */
class LegacyOrderDisplayTest extends TestCase
{
    use RefreshDatabase;

    private function legacyOrder(User $partner): Order
    {
        $unit = product_unit::create(['unit' => 'Doboz', 'quantity' => 1, 'measure' => 'db']);
        $product = Products::create([
            'serial_number' => 'LEG-001', 'title' => 'Megmaradt termék', 'description' => 'Teszt',
            'price' => 1500, 'category_id' => 1, 'unit_id' => $unit->id,
        ]);
        $order = Order::create([
            'user_id' => $partner->id, 'name' => 'Régi Partner Kft.', 'email' => $partner->email,
            'address' => 'Régi út 1.', 'total' => 81500, 'status' => 'kiszállítva',
        ]);
        // Migrated legacy rows: new amount columns are 0, item snapshots are null.
        DB::table('orders')->where('id', $order->id)->update(['subtotal_net' => 0, 'vat_total' => 0, 'gross_total' => 0]);
        Item::create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 2, 'unit_price' => null]);
        // Item of a product that no longer exists, without a stored price.
        DB::table('items')->insert(['order_id' => $order->id, 'product_id' => 999999, 'quantity' => 1, 'unit_price' => null]);

        return $order->fresh();
    }

    public function test_item_without_price_and_product_has_no_price_instead_of_an_error(): void
    {
        $partner = User::factory()->create();
        $order = $this->legacyOrder($partner);
        $orphan = $order->items->firstWhere('product_id', 999999);

        $this->assertNull($orphan->unit_price);
        $this->assertNull($orphan->lineNetValue());
        $this->assertSame('–', Item::formatPrice($orphan->lineNetValue()));
        $this->assertSame('81 500 Ft', Item::formatPrice(81500));
    }

    public function test_admin_and_partner_views_of_a_legacy_order_show_the_stored_total(): void
    {
        $this->withoutVite();
        Queue::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $partner = User::factory()->create(['account_status' => 'active']);
        $order = $this->legacyOrder($partner);

        $this->actingAs($admin)->get(route('adminpanel.orders.view', $order->id))
            ->assertOk()
            ->assertSee('Nettó: 81 500 Ft')
            ->assertSee('Történeti termék')
            ->assertDontSee('Nettó: 0 Ft');

        $this->actingAs($partner)->get(route('account.details', $order->id))
            ->assertOk()
            ->assertSee('81 500 Ft')
            ->assertSee('–');

        $this->actingAs($partner)->get(route('account.orders'))
            ->assertOk()
            ->assertSee('81 500 Ft');

        $this->actingAs($partner)->get(route('account.getpdf', $order->id))->assertOk();
    }
}
