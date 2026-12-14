<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    /** The legal texts of the previous site must stay published unchanged. */
    public function test_legal_pages_show_the_full_published_text(): void
    {
        $this->withoutVite();
        $pages = [
            '/aszf' => ['Az Általános Szolgáltatási Feltételek („ÁSZF”) tartalmazzák az Electro Business Kft.', 'Cégjegyzékszáma: 13 09 189800'],
            '/adatkezelesi-nyilatkozat' => ['Az adatkezelő adatai', 'ugyfelszolgalat@naih.hu'],
            '/impresszum' => ['Cégnév: Electro Business Kft.', 'Servergarden Kft.'],
            '/elallasi-nyilatkozat' => ['Az elállás jogáról bővebben az ászf-en belül olvashat.', 'files/elallasi-nyilatkozat-eb.pdf'],
        ];

        foreach ($pages as $url => $texts) {
            $response = $this->get($url);
            $response->assertOk();
            foreach ($texts as $text) {
                $response->assertSee($text, false);
            }
            $response->assertDontSee('jóváhagyás után', false);
            $response->assertDontSee('Jóváhagyás után töltendő', false);
            $response->assertDontSee('verziózási helyet', false);
        }
    }

    public function test_withdrawal_form_pdf_is_published(): void
    {
        $this->assertFileExists(public_path('files/elallasi-nyilatkozat-eb.pdf'));
    }

    public function test_footer_and_checkout_link_to_the_legal_pages(): void
    {
        $this->withoutVite();
        $html = $this->get('/impresszum')->assertOk()->getContent();
        foreach (['aszf', 'adatkezelesi-nyilatkozat', 'impresszum', 'elallasi-nyilatkozat'] as $path) {
            $this->assertStringContainsString(url($path), $html);
        }

        $checkout = file_get_contents(resource_path('views/pages/checkout.blade.php'));
        $this->assertStringContainsString("route('aszf')", $checkout);
    }
}
