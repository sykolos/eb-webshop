<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WelcomeNoticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_render_the_hidden_welcome_dialog_with_footer_contacts(): void
    {
        $this->withoutVite();
        config(['site.welcome_notice.version' => '2026-12']);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('data-welcome-notice data-welcome-version="2026-12" hidden', $html);
        $this->assertStringContainsString('role="dialog" aria-modal="true" aria-labelledby="eb-welcome-title"', $html);
        $this->assertStringContainsString('Megújult az Electro Business webshop', $html);
        $this->assertStringContainsString('mailto:'.config('site.company.email'), $html);
        $this->assertStringContainsString(config('site.company.phones')[0], $html);
        $this->assertStringContainsString('>Rendben</button>', $html);

        $this->get('/login')->assertOk()->assertSee('data-welcome-notice', false);
    }

    public function test_partner_pages_show_it_too(): void
    {
        $this->withoutVite();
        $partner = User::factory()->create(['account_status' => 'active']);

        $this->actingAs($partner)->get(route('account'))->assertOk()->assertSee('data-welcome-notice', false);
    }

    public function test_switched_off_by_config(): void
    {
        $this->withoutVite();
        config(['site.welcome_notice.enabled' => false]);

        $this->get('/')->assertOk()->assertDontSee('data-welcome-notice', false);
    }

    public function test_admin_panel_does_not_show_it(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('adminpanel'))->assertOk()->assertDontSee('data-welcome-notice', false);
    }
}
