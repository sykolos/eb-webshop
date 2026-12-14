<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Products;
use App\Models\User;
use App\Models\User_invoce;
use App\Models\User_shipping;
use App\Models\product_unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Production case (2026-12-14): a partner's default shipping row was an
 * empty shell (address, city, zipcode NULL). The checkout preselected it and
 * the order insert failed with "Column 'address' cannot be null" (HTTP 500),
 * on the old shop as well.
 */
class CheckoutIncompleteAddressTest extends TestCase
{
    use RefreshDatabase;

    private User $partner;
    private User_shipping $empty;
    private User_shipping $complete;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();

        $this->partner = User::factory()->create(['account_status' => 'active']);
        User_invoce::create([
            'user_id' => $this->partner->id, 'company_name' => 'Lámpa Kft.', 'address' => 'Számla utca 1.',
            'city' => 'Vác', 'state' => 'Pest', 'zipcode' => '2600', 'country' => 'Magyarország', 'vatnumber' => '12345678-1-13',
        ]);
        // Live rows hold NULLs (old nullable schema); the test schema is NOT NULL, so blanks stand in.
        $this->empty = User_shipping::create(['user_id' => $this->partner->id, 'address' => '', 'city' => '', 'zipcode' => '', 'is_default' => true]);
        $this->complete = User_shipping::create([
            'user_id' => $this->partner->id, 'address' => 'Fő út 2.', 'city' => 'Vác', 'zipcode' => '2600',
            'phone' => '+36301234567', 'receiver' => 'Lámpa Kft.',
        ]);

        $unit = product_unit::create(['unit' => 'Doboz', 'quantity' => 1, 'measure' => 'db']);
        $product = Products::create([
            'serial_number' => 'LAMPA-1', 'title' => 'Lámpa', 'description' => 'Teszt',
            'price' => 1000, 'category_id' => 1, 'unit_id' => $unit->id,
        ]);
        $cart = Cart::create(['user_id' => $this->partner->id]);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 2]);
    }

    public function test_ordering_to_an_empty_address_is_a_clear_validation_error_not_a_server_error(): void
    {
        $this->actingAs($this->partner)->from('/checkout')->post(route('validcheckout'), [
            'shipping_address_id' => $this->empty->id,
            'payment_method' => 0,
            'checkout_token' => (string) Str::uuid(),
        ])->assertRedirect('/checkout')->assertSessionHasErrors('shipping_address_id');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('cart_items', 1);
    }

    public function test_checkout_offers_only_complete_addresses_and_preselects_one(): void
    {
        $html = $this->actingAs($this->partner)->get(route('checkout'))->assertOk()->getContent();

        preg_match('#<select name="shipping_address_id".*?</select>#s', $html, $select);
        $this->assertNotEmpty($select);
        $this->assertStringContainsString('<option value="'.$this->complete->id.'" selected', $select[0]);
        $this->assertStringNotContainsString('<option value="'.$this->empty->id.'"', $select[0]);
        $this->assertStringContainsString('1 hiányos szállítási címed nem választható.', $html);
    }

    public function test_the_partner_can_order_to_the_complete_address(): void
    {
        $this->actingAs($this->partner)->post(route('validcheckout'), [
            'shipping_address_id' => $this->complete->id,
            'payment_method' => 0,
            'checkout_token' => (string) Str::uuid(),
        ])->assertOk()->assertViewIs('pages.orderSuccess');

        $this->assertDatabaseHas('orders', ['user_id' => $this->partner->id, 'address' => 'Fő út 2.', 'city' => 'Vác']);
    }

    public function test_only_empty_addresses_disable_the_order_button_with_an_explanation(): void
    {
        $this->complete->delete();

        $this->actingAs($this->partner)->get(route('checkout'))->assertOk()
            ->assertSee('A szállítási címed hiányos')
            ->assertSee('disabled', false);
    }
}
