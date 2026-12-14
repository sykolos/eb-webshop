<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\User;
use App\Services\BannerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BannerAudienceTest extends TestCase
{
    use RefreshDatabase;

    private function banner(string $title, string $audience): Banner
    {
        return Banner::create([
            'slot' => 'hero', 'audience' => $audience, 'title' => $title, 'alt_text' => $title,
            'desktop_path' => 'banners/x/desktop.webp', 'tablet_path' => 'banners/x/tablet.webp', 'mobile_path' => 'banners/x/mobile.webp',
            'is_published' => true,
        ]);
    }

    public function test_service_picks_the_banner_for_guests_and_signed_in_visitors(): void
    {
        $this->banner('Vendég banner', 'guest');
        $this->banner('Partner banner', 'partner');
        $service = app(BannerService::class);

        $this->assertSame('Vendég banner', $service->active('hero', false)->title);
        $this->assertSame('Partner banner', $service->active('hero', true)->title);
    }

    public function test_banner_for_everyone_is_shown_to_both(): void
    {
        $this->banner('Mindenkinek', 'all');
        $service = app(BannerService::class);

        $this->assertSame('Mindenkinek', $service->active('hero', false)->title);
        $this->assertSame('Mindenkinek', $service->active('hero', true)->title);
    }

    public function test_home_page_shows_courbi_to_guests_and_wago_to_partners_and_admins(): void
    {
        $this->withoutVite();
        $this->banner('Fedezze fel Courbi kínálatunkat', 'guest');
        $this->banner('WAGO akciós árlista', 'partner');

        $this->get('/')->assertOk()->assertSee('Fedezze fel Courbi kínálatunkat')->assertDontSee('WAGO akciós árlista');

        $partner = User::factory()->create();
        $this->actingAs($partner)->get('/')->assertOk()->assertSee('WAGO akciós árlista')->assertDontSee('Fedezze fel Courbi kínálatunkat');

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get('/')->assertOk()->assertSee('WAGO akciós árlista');
    }

    public function test_partner_only_banner_is_not_shown_to_guests(): void
    {
        $this->withoutVite();
        $this->banner('Csak partnernek', 'partner');

        $this->get('/')->assertOk()->assertDontSee('Csak partnernek');
    }

    public function test_admin_saves_the_audience_and_defaults_to_everyone(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true]);
        $files = fn () => [
            'desktop' => UploadedFile::fake()->image('d.jpg', 1600, 500),
            'tablet' => UploadedFile::fake()->image('t.jpg', 1200, 675),
            'mobile' => UploadedFile::fake()->image('m.jpg', 900, 1125),
        ];

        $this->actingAs($admin)->post(route('adminpanel.banners.store'), ['slot' => 'hero', 'audience' => 'guest', 'alt_text' => 'A', 'title' => 'Vendégnek'] + $files())->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('adminpanel.banners.store'), ['slot' => 'hero', 'alt_text' => 'B', 'title' => 'Alap'] + $files())->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('adminpanel.banners.store'), ['slot' => 'hero', 'audience' => 'robots', 'alt_text' => 'C'] + $files())->assertSessionHasErrors('audience');

        $this->assertSame('guest', Banner::where('title', 'Vendégnek')->value('audience'));
        $this->assertSame('all', Banner::where('title', 'Alap')->value('audience'));
        $this->actingAs($admin)->get(route('adminpanel.banners'))->assertOk()->assertSee('Csak vendég')->assertSee('Kinek látszik');
    }

    public function test_legacy_import_creates_both_banners_once(): void
    {
        Storage::fake('public');

        $this->artisan('banners:import-legacy')->assertSuccessful();
        $this->artisan('banners:import-legacy')->assertSuccessful();

        $this->assertSame(2, Banner::count());
        $courbi = Banner::where('title', 'Fedezze fel Courbi kínálatunkat')->firstOrFail();
        $wago = Banner::where('title', 'WAGO akciós árlista')->firstOrFail();
        $this->assertSame(['guest', 'partner'], [$courbi->audience, $wago->audience]);
        $this->assertFalse($courbi->image_only);
        $this->assertTrue($wago->image_only);
        $this->assertTrue($courbi->is_published && $wago->is_published);
        $this->assertSame('/shop', $wago->link_url);
        $this->assertSame('Akciós termékek megtekintése', $wago->link_label);
        foreach (['desktop', 'tablet', 'mobile'] as $device) {
            Storage::disk('public')->assertExists($wago->imagePath($device));
            $this->assertStringEndsWith('.webp', $wago->imagePath($device));
        }
    }

    public function test_image_only_hero_has_no_overlay_text_and_links_the_whole_image(): void
    {
        $this->withoutVite();
        $banner = $this->banner('WAGO akciós árlista', 'all');
        $banner->update(['image_only' => true, 'link_url' => '/shop', 'link_label' => 'Akciós termékek megtekintése']);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('home-v6-hero-image', $html);
        $this->assertStringNotContainsString('home-v6-hero__copy', $html);
        $this->assertStringNotContainsString('Akciós termékek megtekintése', $html);
        $this->assertMatchesRegularExpression('#<a href="/shop">\s*<picture>#', $html);
    }

    public function test_normal_hero_keeps_the_overlay(): void
    {
        $this->withoutVite();
        $this->banner('Fedezze fel Courbi kínálatunkat', 'all');

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('home-v6-hero__copy', $html);
        $this->assertStringNotContainsString('home-v6-hero-image', $html);
    }

    public function test_image_only_upload_keeps_the_aspect_ratio(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post(route('adminpanel.banners.store'), [
            'slot' => 'hero', 'alt_text' => 'Kép', 'title' => 'Csak kép', 'image_only' => '1',
            'desktop' => UploadedFile::fake()->image('d.jpg', 2400, 1000),
            'tablet' => UploadedFile::fake()->image('t.jpg', 1000, 500),
            'mobile' => UploadedFile::fake()->image('m.jpg', 1800, 2000),
        ])->assertSessionHasNoErrors();

        $banner = Banner::where('title', 'Csak kép')->firstOrFail();
        $this->assertTrue($banner->image_only);
        $size = fn (string $device) => getimagesizefromstring(Storage::disk('public')->get($banner->imagePath($device)));
        $this->assertSame([1920, 800], array_slice($size('desktop'), 0, 2));
        $this->assertSame([1000, 500], array_slice($size('tablet'), 0, 2));
        $this->assertSame([900, 1000], array_slice($size('mobile'), 0, 2));
    }
}
