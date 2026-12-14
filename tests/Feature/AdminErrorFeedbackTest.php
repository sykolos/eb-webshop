<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Products;
use App\Models\product_unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminErrorFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_refused_category_delete_shows_the_reason_to_the_admin(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['is_admin' => true, 'role' => 'administrator', 'account_status' => 'active']);
        $category = Category::create(['name' => 'Védett kategória', 'slug' => 'vedett-kategoria', 'is_active' => true]);
        $unit = product_unit::create(['unit' => 'db', 'quantity' => 1, 'measure' => 'db', 'is_active' => true]);
        Products::create([
            'serial_number' => 'ERR-001', 'title' => 'Hibaüzenet termék', 'slug' => 'hibauzenet-termek',
            'price' => 1000, 'category_id' => $category->id, 'unit_id' => $unit->id,
        ]);

        $this->actingAs($admin)
            ->from(route('adminpanel.categories'))
            ->followingRedirects()
            ->delete(route('adminpanel.category.destroy', $category->id))
            ->assertOk()
            ->assertSee('Terméket tartalmazó kategória nem törölhető.');

        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_validation_messages_are_hungarian(): void
    {
        $this->withoutVite();
        $partner = User::factory()->create(['account_status' => 'active']);

        $this->actingAs($partner)
            ->post(route('shipping.store'), ['phone' => '', 'zipcode' => '', 'city' => '', 'address' => ''])
            ->assertSessionHasErrors(['receiver' => 'A(z) címzett mező kitöltése kötelező.']);
    }
}
