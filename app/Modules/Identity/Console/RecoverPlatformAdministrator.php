<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Actions\RecoverPlatformAdministrator as Recover;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Única forma de recuperar el acceso (docs/adr/0004). No crea cuentas ni promueve a otras personas. */
#[Signature('sentinel:recover-platform-admin {--email= : Correo del administrador de plataforma}')]
#[Description('Recupera el acceso de un administrador de plataforma existente')]
final class RecoverPlatformAdministrator extends Command
{
    public function handle(Recover $recover): int
    {
        // El enlace permite tomar la cuenta: exige una persona que confirme y lo reciba.
        if (! $this->input->isInteractive()) {
            return $this->reject('Este comando pide confirmación: ejecútalo en una terminal interactiva.');
        }

        $email = $this->option('email') ?? $this->ask('Correo del administrador de plataforma');
        $user = is_string($email) ? User::query()->where('email', User::normalizeEmail($email))->first() : null;

        if ($user === null || ! $user->isPlatformAdministrator()) {
            return $this->reject('Ningún administrador de plataforma tiene ese correo.');
        }

        $this->warn("Se invalidarán la contraseña y las sesiones de {$user->email}.");

        if ($user->status === Status::Inactive) {
            $this->warn('La cuenta está desactivada y se reactivará.');
        }

        if (! $this->confirm('¿Quieres continuar?')) {
            $this->info('No se hizo ningún cambio.');

            return self::FAILURE;
        }

        $link = $recover($user->id);

        if ($link === null) {
            return $this->reject('Ningún administrador de plataforma tiene ese correo.');
        }

        $this->info(sprintf('Abre este enlace para definir una contraseña nueva. Sirve una sola vez y vence en %d minutos:', Recover::MINUTES));
        $this->line($link->url);
        $this->warn('No se volverá a mostrar. No lo compartas ni lo guardes.');

        return self::SUCCESS;
    }

    private function reject(string $reason): int
    {
        $this->error($reason);

        return self::FAILURE;
    }
}
