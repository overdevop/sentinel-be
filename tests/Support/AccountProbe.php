<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Http\Errors\ApiException;
use App\Modules\Identity\Actions\ActivateAccount;
use App\Modules\Identity\Actions\ChangeUserStatus;
use App\Modules\Identity\Actions\UpdateUser;
use App\Modules\Identity\Actions\VerifyCredentials;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Database\Factories\Identity\UserFactory;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use Tests\TestCase;

/** Actúa sobre una cuenta. AccountRaceTest la ejecuta en varios procesos a la vez; no es parte de la suite. */
final class AccountProbe extends TestCase
{
    #[DoesNotPerformAssertions]
    public function test_acts_on_the_account(): void
    {
        $id = (string) getenv('PROBE_USER');
        $user = User::query()->findOrFail($id);
        ConcurrentProcesses::waitForStart();

        match (getenv('PROBE_TASK')) {
            'activate' => $this->report(app(ActivateAccount::class)((string) getenv('PROBE_TOKEN'), (string) getenv('PROBE_PASSWORD')) ? 'activada' : 'rechazada'),
            'deactivate' => $this->deactivate($id),
            'toggle' => $this->toggle($id),
            'stale' => $this->saveStaleModel($user),
            default => $this->login($user->email),
        };
    }

    private function deactivate(string $id): void
    {
        try {
            app(UpdateUser::class)($id, ['status' => 'inactive'], AuditActor::system());
            $this->report('desactivada');
        } catch (ApiException $exception) {
            $this->report($exception->error->value);
        }
    }

    private function toggle(string $id): void
    {
        foreach (range(1, 15) as $_) {
            app(ChangeUserStatus::class)($id, Status::Inactive, AuditActor::system());
            app(ChangeUserStatus::class)($id, Status::Active, AuditActor::system());
        }
    }

    /** Guarda cambios de estado a partir de una lectura anterior, sin bloquear la cuenta. */
    private function saveStaleModel(User $user): void
    {
        foreach (range(1, 15) as $_) {
            $user->status = $user->status === Status::Active ? Status::Inactive : Status::Active;
            $user->save();
        }
    }

    /** Versión con la que quedaría abierta cada sesión. */
    private function login(string $email): void
    {
        foreach (range(1, 30) as $_) {
            $user = app(VerifyCredentials::class)($email, UserFactory::PASSWORD);

            if ($user !== null) {
                $this->report("sesión:{$user->session_version}");
            }
        }
    }

    private function report(string $message): void
    {
        fwrite(STDOUT, "[{$message}]");
    }
}
