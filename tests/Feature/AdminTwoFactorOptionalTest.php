<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTwoFactorOptionalTest extends TestCase
{
    use RefreshDatabase;

    private function enrolledAdmin(): User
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

    public function test_admin_without_enrolment_is_not_forced_when_not_required(): void
    {
        config(['two_factor.required' => false]);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('adminpanel'))->assertOk();
    }

    public function test_admin_without_enrolment_is_sent_to_setup_when_required(): void
    {
        config(['two_factor.required' => true]);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('adminpanel'))->assertRedirect(route('admin.2fa.setup'));
    }

    public function test_enrolled_admin_still_gets_the_code_challenge_when_not_required(): void
    {
        config(['two_factor.required' => false]);

        $this->actingAs($this->enrolledAdmin())->get(route('adminpanel'))->assertRedirect(route('admin.2fa.challenge'));
    }

    public function test_reset_command_removes_enrolment_and_opens_the_panel_when_not_required(): void
    {
        config(['two_factor.required' => false]);
        $admin = $this->enrolledAdmin();

        $this->artisan('admin:2fa-reset', ['email' => $admin->email, '--force' => true])->assertSuccessful();

        $admin->refresh();
        $this->assertNull($admin->two_factor_secret);
        $this->assertNull($admin->two_factor_confirmed_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.2fa.reset_cli']);
        $this->actingAs($admin)->get(route('adminpanel'))->assertOk();
    }

    public function test_reset_command_rejects_unknown_email(): void
    {
        $this->artisan('admin:2fa-reset', ['email' => 'nobody@example.test', '--force' => true])->assertFailed();
    }
}
