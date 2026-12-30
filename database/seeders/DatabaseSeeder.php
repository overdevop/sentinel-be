<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Datos ficticios para el entorno local. Repetirlo devuelve estas cuentas a su estado inicial, sin tocar las demás.
 *
 * Una cuenta u organización es suya solo si coinciden el identificador reservado y el correo o el nombre. Ante cualquier
 * otra coincidencia, o si la cuenta administra la plataforma, falla y no cambia nada.
 *
 * No crea un administrador de plataforma: impediría inicializar el primero.
 */
final class DatabaseSeeder extends Seeder
{
    private const string NORTH = '01jex0rg00000000000000000a';

    private const string SOUTH = '01jex0rg00000000000000000b';

    /** Final del identificador reservado de cada cuenta. No lo cambies: así se reconocen las ya creadas. */
    private const array ACCOUNTS = [
        'administracion.norte' => '01', 'liderazgo.norte' => '02', 'desarrollo.norte' => '03', 'observacion.norte' => '04',
        'administracion.sur' => '05', 'liderazgo.sur' => '06', 'desarrollo.sur' => '07', 'observacion.sur' => '08',
        'ambas' => '09', 'usuario.inactivo' => '10', 'membresia.inactiva' => '11',
    ];

    public function run(): void
    {
        // Lista de entornos permitidos: uno desconocido o sin definir se trata como producción.
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Los datos ficticios solo se pueden crear en un entorno local o de pruebas.');
        }

        // Una contraseña nueva en cada ejecución: el repositorio es público y no debe contener ninguna que funcione.
        $password = Str::password(20, symbols: false);

        DB::transaction(function () use ($password): void {
            $north = $this->organization(self::NORTH, 'Organización Demo Norte');
            $south = $this->organization(self::SOUTH, 'Organización Demo Sur');

            foreach (['norte' => $north, 'sur' => $south] as $suffix => $organization) {
                $this->member($this->user("administracion.{$suffix}", $password), $organization, Role::OrganizationAdmin);
                $this->member($this->user("liderazgo.{$suffix}", $password), $organization, Role::TechLead);
                $this->member($this->user("desarrollo.{$suffix}", $password), $organization, Role::Developer);
                $this->member($this->user("observacion.{$suffix}", $password), $organization, Role::Observer);
            }

            $both = $this->user('ambas', $password);
            $this->member($both, $north, Role::OrganizationAdmin);
            $this->member($both, $south, Role::Observer);

            $this->member($this->user('usuario.inactivo', $password, Status::Inactive), $north, Role::Developer);
            $this->member($this->user('membresia.inactiva', $password), $north, Role::Developer, Status::Inactive);
        });

        $this->command?->info("Contraseña de las cuentas ficticias, válida hasta la próxima ejecución: {$password}");
    }

    private function organization(string $id, string $name): Organization
    {
        $organization = Organization::query()->lockForUpdate()->find($id) ?? new Organization;

        if ($organization->exists && $organization->name !== $name) {
            throw $this->conflict("la organización {$id}");
        }

        $organization->id = $id;
        $organization->name = $name;
        $organization->status = Status::Active;
        $organization->save();

        return $organization;
    }

    private function user(string $account, #[\SensitiveParameter] string $password, Status $status = Status::Active): User
    {
        // example.com está reservado para ejemplos: no pertenece a nadie.
        $email = "{$account}@example.com";
        $id = '01jexvsrdem0000000000000'.self::ACCOUNTS[$account];
        $user = User::query()->where('id', $id)->orWhere('email', $email)->lockForUpdate()->first() ?? new User;

        if ($user->exists && ($user->id !== $id || $user->email !== $email || $user->isPlatformAdministrator())) {
            throw $this->conflict("la cuenta {$email}");
        }

        $user->id = $id;
        $user->email = $email;
        $user->name = 'Demo '.Str::headline(str_replace('.', ' ', $account));
        $user->status = $status;
        $user->password = $password;
        $user->save();

        return $user;
    }

    private function conflict(string $subject): RuntimeException
    {
        return new RuntimeException("No se cambió nada: {$subject} ya existe y no es un dato ficticio que se pueda restaurar.");
    }

    private function member(User $user, Organization $organization, Role $role, Status $status = Status::Active): void
    {
        $membership = Membership::query()->whereBelongsTo($user)->whereBelongsTo($organization)->first() ?? new Membership;
        $membership->user()->associate($user);
        $membership->organization()->associate($organization);
        $membership->role = $role;
        $membership->status = $status;
        $membership->save();
    }
}
