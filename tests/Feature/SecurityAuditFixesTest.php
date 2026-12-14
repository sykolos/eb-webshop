<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustHosts;
use App\Models\Cart;
use App\Models\Products;
use App\Models\User;
use App\Models\product_unit;
use App\Services\CartService;
use App\Services\TotpService;
use App\Support\BackupRetention;
use App\Support\SafeRedirect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Regression tests for the 2026-12-09 security and risk review.
 */
class SecurityAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_return_to_only_accepts_same_site_paths(): void
    {
        $this->assertSame('/shop?category=5', SafeRedirect::localPath('/shop?category=5'));
        foreach (['//evil.example', '/\\evil.example', 'https://evil.example', "/\tevil", 'shop', '', null, ['x']] as $value) {
            $this->assertNull(SafeRedirect::localPath($value));
        }

        $user = User::factory()->create(['password' => bcrypt('valid-password')]);
        $this->post(route('login.submit'), [
            'email' => $user->email,
            'password' => 'valid-password',
            'return_to' => '/\\evil.example',
        ])->assertRedirect('/');
    }

    public function test_login_is_limited_per_ip_across_many_email_addresses(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post(route('login.submit'), ['email' => "guess{$i}@example.test", 'password' => 'wrong-password'])
                ->assertStatus(302);
        }

        $this->post(route('login.submit'), ['email' => 'guess-last@example.test', 'password' => 'wrong-password'])
            ->assertStatus(429);
    }

    public function test_two_factor_challenge_is_rate_limited(): void
    {
        $admin = $this->adminWithTwoFactor();

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($admin)->post(route('admin.2fa.verify'), ['code' => '000000'])->assertStatus(302);
        }

        $this->actingAs($admin)->post(route('admin.2fa.verify'), ['code' => '000000'])->assertStatus(429);
    }

    public function test_admin_without_two_factor_is_sent_to_enrolment_when_required(): void
    {
        $this->withoutVite();
        config(['two_factor.required' => true]);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('adminpanel'))->assertRedirect(route('admin.2fa.setup'));
        $this->actingAs($admin)->get(route('admin.2fa.setup'))->assertOk();
    }

    public function test_two_factor_cannot_be_disabled_when_required(): void
    {
        config(['two_factor.required' => true]);
        $admin = $this->adminWithTwoFactor();
        $admin->forceFill(['password' => bcrypt('admin-password')])->save();

        $this->actingAs($admin)
            ->withSession([config('two_factor.verified_session_key') => $admin->id])
            ->post(route('admin.2fa.disable'), ['password' => 'admin-password'])
            ->assertSessionHasErrors('password');

        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());
    }

    public function test_trusted_hosts_cover_the_application_url_and_configured_extras_only(): void
    {
        config(['app.url' => 'https://ebtest.dekor26.hu', 'app.trusted_hosts' => 'electrobusiness.hu']);
        $patterns = array_filter((new TrustHosts(app()))->hosts());

        $matches = fn (string $host) => collect($patterns)->contains(fn (string $pattern) => preg_match('{'.$pattern.'}i', $host) === 1);

        $this->assertTrue($matches('ebtest.dekor26.hu'));
        $this->assertTrue($matches('www.ebtest.dekor26.hu'));
        $this->assertTrue($matches('electrobusiness.hu'));
        $this->assertFalse($matches('evil.example'));
        $this->assertFalse($matches('ebtest.dekor26.hu.evil.example'));
        $this->assertContains(\App\Http\Middleware\TrustHosts::class, (new \ReflectionProperty(\App\Http\Kernel::class, 'middleware'))->getValue(app(\App\Http\Kernel::class)));
    }

    public function test_password_change_rotates_remember_token_and_keeps_the_user_signed_in(): void
    {
        $user = User::factory()->create(['password' => bcrypt('old-password-1')]);
        $user->forceFill(['remember_token' => 'old-token'])->save();

        $this->actingAs($user)->post(route('update-password'), [
            'old_password' => 'old-password-1',
            'new_password' => 'new-password-2',
            'new_password_confirmation' => 'new-password-2',
        ])->assertSessionHas('status');

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('new-password-2', $fresh->password));
        $this->assertNotSame('old-token', $fresh->remember_token);
        $this->assertAuthenticatedAs($fresh);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.password.changed', 'user_id' => $user->id]);
    }

    public function test_registration_honeypot_creates_nothing(): void
    {
        $this->post(route('register.submit'), [
            'name' => 'Bot Name',
            'email' => 'bot@example.test',
            'company_name' => 'Bot Kft.',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'website' => 'http://spam.example',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseMissing('users', ['email' => 'bot@example.test']);
    }

    public function test_cart_quantity_has_an_upper_bound(): void
    {
        $user = User::factory()->create();
        $product = $this->product();
        $carts = app(CartService::class);

        $this->actingAs($user)
            ->postJson(route('addtocart', ['id' => $product->id, 'q' => 1, 'm' => 'x']), ['quantity' => CartService::MAX_QUANTITY + 1])
            ->assertStatus(422);

        $carts->add($user, $product->id, CartService::MAX_QUANTITY);
        try {
            $carts->add($user, $product->id, 1);
            $this->fail('Exceeding the cart line maximum must be refused.');
        } catch (ValidationException) {
        }

        $this->assertSame(CartService::MAX_QUANTITY, $carts->count($user));

        // Session carts merged at login are capped instead of failing the login.
        $carts->migrateSession($user, [['product' => ['id' => $product->id], 'quantity' => 50]]);
        $this->assertSame(CartService::MAX_QUANTITY, $carts->count($user));
    }

    public function test_catalog_search_rejects_arrays_and_overlong_terms_instead_of_failing(): void
    {
        $this->get(route('orderpage', ['search' => ['a', 'b']]))->assertStatus(302)->assertSessionHasErrors('search');
        $this->get(route('orderpage', ['search' => str_repeat('a', 101)]))->assertSessionHasErrors('search');
        $this->getJson(route('shop.quick.products', ['search' => ['a']]))->assertStatus(422);
        $this->getJson(route('search.autocomplete', ['q' => ['a']]))->assertOk()->assertJson(['results' => []]);
    }

    public function test_svg_product_images_are_rejected(): void
    {
        $this->assertNotContains('mimes:jpeg,png,jpg,gif,webp,svg', (new \App\Http\Requests\ProductStoreRequest())->rules()['image']);
        $this->assertNotContains('mimes:jpeg,png,jpg,gif,webp,svg', (new \App\Http\Requests\ProductUpdateRequest())->rules()['image']);
    }

    public function test_session_lifetime_is_capped(): void
    {
        $this->assertLessThanOrEqual(720, config('session.lifetime'));
    }

    public function test_order_and_item_lookup_indexes_exist(): void
    {
        $leading = fn (string $table) => collect(Schema::getIndexes($table))->map(fn (array $index) => $index['columns'][0] ?? null)->all();

        $this->assertContains('user_id', $leading('orders'));
        $this->assertContains('order_id', $leading('items'));
        $this->assertContains('product_id', $leading('items'));
    }

    public function test_database_backup_writes_a_compressed_dump_and_prunes_old_ones(): void
    {
        $directory = sys_get_temp_dir().'/eb-backup-test-'.uniqid();
        $database = $directory.'/source.sqlite';
        mkdir($directory, 0700, true);
        file_put_contents($database, 'SQLite format 3 test payload');
        foreach (['20000101T000000Z', '20000102T000000Z', '20000103T000000Z'] as $stamp) {
            touch("$directory/db-$stamp-scheduled.sqlite.gz");
        }

        config(['database.connections.backup_probe' => ['driver' => 'sqlite', 'database' => $database]]);

        try {
            $this->artisan('backup:database', ['--path' => $directory, '--keep' => 2, '--label' => 'pre-deploy', '--connection' => 'backup_probe'])->assertSuccessful();

            $files = glob("$directory/db-*") ?: [];
            sort($files);
            $this->assertCount(2, $files);
            $this->assertStringEndsWith('-pre-deploy.sqlite.gz', end($files));
            $this->assertSame('SQLite format 3 test payload', gzdecode(file_get_contents(end($files))));
        } finally {
            array_map('unlink', glob("$directory/*") ?: []);
            rmdir($directory);
        }
    }

    public function test_mysql_backup_passes_the_password_only_through_the_environment(): void
    {
        $directory = sys_get_temp_dir().'/eb-mysql-backup-test-'.uniqid();
        mkdir($directory, 0700, true);
        $fake = "$directory/fake-mysqldump";
        file_put_contents($fake, "#!/bin/sh\necho \"-- args: \$*\"\necho \"-- pwd: \$MYSQL_PWD\"\n");
        chmod($fake, 0700);
        config([
            'backup.mysqldump_binary' => $fake,
            'database.connections.mysql_probe' => [
                'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => '3306',
                'database' => 'eb_db', 'username' => 'eb_user', 'password' => 's3cret-value',
            ],
        ]);

        try {
            $this->artisan('backup:database', ['--path' => $directory, '--connection' => 'mysql_probe'])->assertSuccessful();
            $dumps = glob("$directory/db-*.sql.gz") ?: [];
            $this->assertCount(1, $dumps);
            $sql = gzdecode(file_get_contents($dumps[0]));
            $this->assertStringContainsString('--single-transaction', $sql);
            $this->assertStringContainsString('eb_db', $sql);
            $this->assertStringContainsString('-- pwd: s3cret-value', $sql);
            $this->assertStringNotContainsString('s3cret-value', explode("\n", $sql)[0]);
        } finally {
            array_map('unlink', glob("$directory/*") ?: []);
            rmdir($directory);
        }
    }

    public function test_backup_retention_ignores_partial_files(): void
    {
        $directory = sys_get_temp_dir().'/eb-retention-test-'.uniqid();
        mkdir($directory);
        foreach (['files-1.tar.gz', 'files-2.tar.gz', 'files-3.tar.gz', 'files-4.tar.gz.partial'] as $name) {
            touch("$directory/$name");
        }

        try {
            $this->assertSame(2, BackupRetention::prune($directory, 'files-', 1));
            $this->assertFileExists("$directory/files-3.tar.gz");
            $this->assertFileExists("$directory/files-4.tar.gz.partial");
        } finally {
            array_map('unlink', glob("$directory/*") ?: []);
            rmdir($directory);
        }
    }

    public function test_checkout_service_empties_the_cart_together_with_the_order(): void
    {
        $user = User::factory()->create();
        \App\Models\User_invoce::create([
            'user_id' => $user->id, 'company_name' => 'Teszt Kft.', 'address' => 'Számla utca 1.', 'city' => 'Budapest',
            'state' => 'Budapest', 'zipcode' => '1111', 'country' => 'Magyarország', 'vatnumber' => '12345678-1-42',
        ]);
        $shipping = \App\Models\User_shipping::create([
            'user_id' => $user->id, 'address' => 'Teszt utca 1.', 'city' => 'Budapest', 'zipcode' => '1111',
            'phone' => '0612345678', 'receiver' => 'Teszt Elek',
        ]);
        $cart = Cart::create(['user_id' => $user->id]);
        \App\Models\CartItem::create(['cart_id' => $cart->id, 'product_id' => $this->product()->id, 'quantity' => 2]);

        app(\App\Services\CheckoutService::class)->createOrder($user, [
            'shipping_address_id' => $shipping->id,
            'payment_method' => 0,
            'checkout_token' => (string) \Illuminate\Support\Str::uuid(),
        ], $cart);

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('cart_items', 0);
        $this->assertNotNull($cart->fresh()->converted_at);
    }

    private function adminWithTwoFactor(): User
    {
        $totp = app(TotpService::class);
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->forceFill([
            'two_factor_secret' => $totp->generateSecret(),
            'two_factor_recovery_codes' => $totp->recoveryCodes(),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $admin;
    }

    private function product(): Products
    {
        $unit = product_unit::create(['unit' => 'Doboz', 'quantity' => 1, 'measure' => 'db']);

        return Products::create([
            'serial_number' => 'SEC-1',
            'title' => 'Biztonsági teszttermék',
            'description' => 'teszt',
            'price' => 1000,
            'category_id' => 1,
            'unit_id' => $unit->id,
        ]);
    }
}
