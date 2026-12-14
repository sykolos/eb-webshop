<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Models\User_invoce;
use App\Models\User_shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountOverviewTest extends TestCase
{
    use RefreshDatabase;

    private function partner(): User
    {
        $partner = User::factory()->create(['account_status' => 'active']);
        User_invoce::create([
            'user_id' => $partner->id, 'company_name' => 'Kolos Kft.', 'country' => 'Magyarország', 'state' => 'Pest',
            'zipcode' => '2600', 'city' => 'Vác', 'address' => 'Alsó u. 81.', 'vatnumber' => '12344567-1-23',
        ]);
        User_shipping::create([
            'user_id' => $partner->id, 'receiver' => 'Kolos János', 'phone' => '+36301234567',
            'zipcode' => '2600', 'city' => 'Vác', 'address' => 'Avar utca 5.', 'comment' => 'Hívjanak előtte.',
        ]);

        return $partner;
    }

    public function test_overview_shows_data_cards_and_recent_orders_with_status_badges(): void
    {
        $this->withoutVite();
        $partner = $this->partner();
        $pending = Order::create(['user_id' => $partner->id, 'name' => 'Kolos Kft.', 'email' => $partner->email, 'address' => 'Avar utca 5.', 'total' => 12000, 'status' => 'függőben']);
        Order::create(['user_id' => $partner->id, 'name' => 'Kolos Kft.', 'email' => $partner->email, 'address' => 'Avar utca 5.', 'total' => 5000, 'status' => 'kiszállítva']);

        $html = $this->actingAs($partner)->get(route('account'))->assertOk()->getContent();

        $this->assertStringContainsString('Számlázási adatok', $html);
        $this->assertStringContainsString('Szállítási cím', $html);
        $this->assertStringContainsString('<dt>Adószám</dt><dd>12344567-1-23</dd>', $html);
        $this->assertStringContainsString('account-v6-recent-orders', $html);
        $this->assertStringContainsString('>'.$pending->displayNumber().'</a></td>', $html);
        $this->assertStringContainsString('<span class="v6-status v6-status--warning">függőben</span>', $html);
        $this->assertStringContainsString('<span class="v6-status v6-status--success">kiszállítva</span>', $html);
        $this->assertStringContainsString(route('account.details', $pending->id), $html);
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('account'), '#').'"\s+aria-current="page"#', $html);
    }

    public function test_account_pages_contain_no_emoji(): void
    {
        $this->withoutVite();
        $partner = $this->partner();

        foreach (['account', 'account.orders', 'account.favorites', 'account.modify'] as $route) {
            $html = $this->actingAs($partner)->get(route($route))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $html, $route);
        }
    }

    public function test_overview_without_orders_or_addresses_renders_empty_states(): void
    {
        $this->withoutVite();
        $partner = User::factory()->create(['account_status' => 'active']);

        $this->actingAs($partner)->get(route('account'))->assertOk()
            ->assertSee('Még nincs rendelés.')
            ->assertSee('Még nincs megadott számlázási adat.');
    }
}
