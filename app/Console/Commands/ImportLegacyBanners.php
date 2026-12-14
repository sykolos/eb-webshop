<?php

namespace App\Console\Commands;

use App\Models\Banner;
use App\Services\BannerService;
use Illuminate\Console\Command;

/**
 * Recreates the two hero banners of the previous site (resources/views/pages/
 * components/home/header.blade.php on the old live code): Courbi for guests,
 * WAGO for signed-in partners. Idempotent: an existing banner with the same
 * slot and title is left untouched.
 */
class ImportLegacyBanners extends Command
{
    protected $signature = 'banners:import-legacy';

    protected $description = 'A régi oldal Courbi (vendég) és WAGO (partner) hero bannerének átvétele.';

    /** Texts, links and images as on the previous site; the old site had no tablet or Courbi mobile image. */
    public const LEGACY = [
        [
            'title' => 'Fedezze fel Courbi kínálatunkat',
            'alt_text' => 'Courbi Banner',
            'link_label' => 'Termékek megtekintése',
            'audience' => 'guest',
            'image_only' => false,
            'images' => ['desktop' => 'img/courbi_banner.jpg', 'tablet' => 'img/courbi_banner.jpg', 'mobile' => 'img/courbi_banner.jpg'],
        ],
        [
            'title' => 'WAGO akciós árlista',
            'alt_text' => 'WAGO akciós banner',
            'link_label' => 'Akciós termékek megtekintése',
            'audience' => 'partner',
            // The WAGO image carries its own text and prices: shown whole, uncropped, without overlay.
            'image_only' => true,
            'images' => ['desktop' => 'img/wago_banner_updated.jpg', 'tablet' => 'img/wago_banner_updated.jpg', 'mobile' => 'img/wago_banner_mobile_updated.jpg'],
        ],
    ];

    public function handle(BannerService $banners): int
    {
        foreach (self::LEGACY as $legacy) {
            if (Banner::query()->where('slot', 'hero')->where('title', $legacy['title'])->exists()) {
                $this->line('Már megvan, kihagyva: '.$legacy['title']);
                continue;
            }

            foreach ($legacy['images'] as $source) {
                if (!is_file(public_path($source))) {
                    $this->error('Hiányzó kép: public/'.$source);

                    return self::FAILURE;
                }
            }

            $banner = new Banner([
                'slot' => 'hero',
                'audience' => $legacy['audience'],
                'image_only' => $legacy['image_only'],
                'title' => $legacy['title'],
                'alt_text' => $legacy['alt_text'],
                'link_url' => '/shop',
                'link_label' => $legacy['link_label'],
                'sort_order' => 0,
                'is_published' => true,
            ]);
            foreach ($legacy['images'] as $device => $source) {
                $banner->{$device.'_path'} = $banners->storeVariantFromPath(public_path($source), $device, $legacy['image_only']);
            }
            $banner->save();
            $this->info('Létrehozva és publikálva: '.$legacy['title'].' ('.Banner::AUDIENCES[$legacy['audience']].')');
        }

        return self::SUCCESS;
    }
}
