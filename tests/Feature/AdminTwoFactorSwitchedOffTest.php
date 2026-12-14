<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ADMIN_2FA_ENABLED=false (production default): no code, no enrolment, secrets kept. */
class AdminTwoFactorSwitchedOffTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['two_factor.enabled' => false, 'two_factor.required' => true]);
    }

    private function enrolledAdmin(string $password = 'secret-pass-123'): User
    {
        $totp = app(TotpService::class);
        $admin = User::factory()->create(['is_admin' => true, 'password' => bcrypt($password)]);
        $admin->forceFill([
            'two_factor_secret' => $totp->generateSecret(),
            'two_factor_recovery_codes' => $totp->recoveryCodes(),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $admin;
    }

    public function test_default_is_switched_off(): void
    {
        $this->assertStringContainsString("env('ADMIN_2FA_ENABLED', false)", file_get_contents(config_path('two_factor.php')));
    }

    public function test_enrolled_admin_opens_the_panel_without_a_code_and_keeps_the_secret(): void
    {
        $admin = $this->enrolledAdmin();

        $this->actingAs($admin)->get(route('adminpanel'))->assertOk();
        $this->assertNotNull($admin->refresh()->two_factor_secret);
    }

    public function test_unenrolled_admin_is_not_sent_to_setup_even_if_required(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('adminpanel'))->assertOk();
    }

    public function test_two_factor_pages_redirect_to_the_admin_panel(): void
    {
        $admin = $this->enrolledAdmin();

        $this->actingAs($admin)->get(route('admin.2fa.challenge'))->assertRedirect(route('adminpanel'));
        $this->actingAs($admin)->get(route('admin.2fa.setup'))->assertRedirect(route('adminpanel'));
        $this->actingAs($admin)->post(route('admin.2fa.verify'), ['code' => '123456'])->assertRedirect(route('adminpanel'));
    }

    public function test_login_of_enrolled_admin_skips_the_challenge(): void
    {
        $admin = $this->enrolledAdmin('secret-pass-123');

        $response = $this->post(route('login.submit'), ['email' => $admin->email, 'password' => 'secret-pass-123']);

        $response->assertRedirect();
        $this->assertNotSame(route('admin.2fa.challenge'), $response->headers->get('Location'));
        $this->assertAuthenticatedAs($admin);
    }
}
