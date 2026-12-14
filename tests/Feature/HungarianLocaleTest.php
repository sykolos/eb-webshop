<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HungarianLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_reset_email_is_hungarian(): void
    {
        $user = User::factory()->create();
        $mail = (new ResetPassword('token'))->toMail($user);

        $this->assertSame('Jelszó-visszaállítás', $mail->subject);
        $this->assertSame('Jelszó visszaállítása', $mail->actionText);

        $html = (string) $mail->render();
        $this->assertStringContainsString('jelszó-visszaállítást kértek', $html);
        $this->assertStringContainsString('Minden jog fenntartva.', $html);
        $this->assertStringContainsString('gomb nem működik', $html);
        $this->assertStringNotContainsString('You are receiving', $html);
    }

    public function test_error_pages_are_hungarian(): void
    {
        $expected = [
            403 => 'Ehhez az oldalhoz nincs jogosultságod.',
            419 => 'A munkamenet lejárt.',
            429 => 'Túl sok kérés érkezett rövid idő alatt.',
            500 => 'Átmeneti szerverhiba',
            503 => 'Rövid karbantartás',
        ];

        foreach ($expected as $code => $text) {
            $html = view('errors.'.$code)->render();
            $this->assertStringContainsString($text, $html, "errors.$code");
        }
    }
}
