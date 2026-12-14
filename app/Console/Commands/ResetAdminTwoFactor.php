<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;

/**
 * Lockout recovery: removes one user's two-factor enrolment from the server.
 * With ADMIN_2FA_REQUIRED=true the admin is asked to enrol again at the next
 * admin request; with false the admin panel opens without a code.
 */
class ResetAdminTwoFactor extends Command
{
    protected $signature = 'admin:2fa-reset {email : A felhasználó e-mail címe} {--force : Megerősítés kérése nélkül}';

    protected $description = 'Egy felhasználó kétlépcsős belépésének törlése (kizárás esetére).';

    public function handle(AuditLogger $audit): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (!$user) {
            $this->error('Nincs ilyen e-mail című felhasználó.');

            return self::FAILURE;
        }

        if (!$user->hasTwoFactorEnabled() && blank($user->two_factor_secret)) {
            $this->info('Ennél a felhasználónál nincs beállítva kétlépcsős belépés.');

            return self::SUCCESS;
        }

        if (!$this->option('force') && !$this->confirm('Törlöd '.$user->email.' kétlépcsős belépését?')) {
            $this->line('Megszakítva, nem változott semmi.');

            return self::FAILURE;
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
        $audit->record('admin.2fa.reset_cli', $user);

        $this->info('A kétlépcsős belépés törölve: '.$user->email.'. A már bejelentkezett munkamenetek a következő kérésnél újra belépést vagy beállítást kérnek.');

        return self::SUCCESS;
    }
}
