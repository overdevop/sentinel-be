<?php

declare(strict_types=1);

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Actions\CreateFirstPlatformAdministrator;
use App\Modules\Identity\Actions\PasswordPolicy;
use App\Modules\Identity\Models\PlatformAdministrator;
use App\Modules\Identity\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/** La contraseña nunca se recibe como argumento: quedaría en el historial y en la lista de procesos (docs/adr/0004). */
#[Signature('sentinel:create-platform-admin
    {--name= : Nombre de la persona}
    {--email= : Correo con el que iniciará sesión}
    {--password-file= : Archivo con la contraseña, o - para leerla de la entrada estándar. Sin esta opción se pide de forma oculta}')]
#[Description('Crea el primer administrador de plataforma')]
final class CreatePlatformAdministrator extends Command
{
    public function handle(CreateFirstPlatformAdministrator $create, PasswordPolicy $policy): int
    {
        // Se comprueba antes de pedir los datos, y otra vez con bloqueo al crearlo.
        if (PlatformAdministrator::query()->exists()) {
            return $this->reject('Ya existe un administrador de plataforma.');
        }

        $data = ['name' => $this->value('name', 'Nombre'), 'email' => $this->value('email', 'Correo')];
        $data['email'] = User::normalizeEmail($data['email']);
        $validator = Validator::make($data, ['name' => ['required', 'max:120'], 'email' => ['required', 'email', 'max:254']]);

        if ($validator->fails()) {
            return $this->reject($validator->errors()->has('name') ? 'El nombre es obligatorio y admite hasta 120 caracteres.' : 'El correo no es válido.');
        }

        // Una cuenta existente no se promueve: su contraseña podría conocerla otra persona.
        if (User::query()->where('email', $data['email'])->exists()) {
            return $this->reject('Ya existe una cuenta con ese correo.');
        }

        $password = $this->password();

        if ($password === null) {
            return self::FAILURE;
        }

        $problem = $policy->problem($password);

        if ($problem !== null) {
            return $this->reject($problem);
        }

        if ($create($data['name'], $data['email'], $password) === null) {
            return $this->reject('Ya existe un administrador de plataforma.');
        }

        $this->info('Administrador de plataforma creado. Ya puede iniciar sesión.');

        return self::SUCCESS;
    }

    private function value(string $option, string $question): string
    {
        $value = $this->option($option) ?? ($this->input->isInteractive() ? $this->ask($question) : null);

        return is_string($value) ? trim($value) : '';
    }

    /** Null si no se pudo obtener. El motivo ya se mostró. */
    private function password(): ?string
    {
        $file = $this->option('password-file');

        if (is_string($file)) {
            if ($file === '-' && stream_isatty(STDIN)) {
                $this->error('La contraseña se vería al escribirla. Omite --password-file para introducirla de forma oculta.');

                return null;
            }

            $content = @file_get_contents($file === '-' ? 'php://stdin' : $file, length: 1024);

            if ($content === false) {
                $this->error('No se pudo leer el archivo de la contraseña.');

                return null;
            }

            // Los editores y echo añaden un salto de línea al final, que no forma parte de la contraseña.
            return (string) preg_replace('/\r?\n\z/', '', $content);
        }

        if (! $this->input->isInteractive()) {
            $this->error('Indica la contraseña con --password-file.');

            return null;
        }

        // Sin alternativa visible: si la terminal no puede ocultarla, falla.
        $password = $this->secret('Contraseña (entre 15 y 128 caracteres)', false);

        if (! is_string($password) || $password !== $this->secret('Repite la contraseña', false)) {
            $this->error('Las contraseñas no coinciden.');

            return null;
        }

        return $password;
    }

    private function reject(string $reason): int
    {
        $this->error($reason);

        return self::FAILURE;
    }
}
