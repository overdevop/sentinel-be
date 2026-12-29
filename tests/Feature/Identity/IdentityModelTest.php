<?php

declare(strict_types=1);

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('usa identificadores opacos en los tres modelos', function (): void {
    $membership = Membership::factory()->create();

    expect([$membership->id, $membership->organization_id, $membership->user_id])
        ->each->toMatch('/^[0-9a-hjkmnp-tv-z]{26}$/');
});

it('permite que un usuario pertenezca a varias organizaciones', function (): void {
    $user = User::factory()->has(Membership::factory()->count(2))->create();

    expect($user->memberships()->distinct()->count('organization_id'))->toBe(2);
});

it('impide repetir la membresía de un usuario, aunque esté inactiva', function (): void {
    $membership = Membership::factory()->inactive()->create();

    Membership::factory()->create($membership->only('organization_id', 'user_id'));
})->throws(UniqueConstraintViolationException::class);

it('impide una membresía sin usuario u organización existentes', function (string $column): void {
    Membership::factory()->create([$column => (string) Str::ulid()]);
})->with(['organization_id', 'user_id'])->throws(QueryException::class);

it('desactiva una membresía sin modificar al usuario ni sus otras membresías', function (): void {
    [$first, $second] = Membership::factory()->count(2)->for(User::factory())->create()->all();

    $first->status = Status::Inactive;
    $first->save();

    expect(Membership::findOrFail($first->id)->status)->toBe(Status::Inactive)
        ->and(Membership::findOrFail($second->id)->status)->toBe(Status::Active)
        ->and(User::findOrFail($first->user_id)->status)->toBe(Status::Active)
        ->and(Organization::findOrFail($first->organization_id)->status)->toBe(Status::Active);
});

it('desactiva un usuario o una organización sin modificar sus membresías', function (string $relation): void {
    $membership = Membership::factory()->create();
    $related = $relation === 'user' ? $membership->user()->firstOrFail() : $membership->organization()->firstOrFail();

    $related->status = Status::Inactive;
    $related->save();

    expect(Membership::findOrFail($membership->id)->status)->toBe(Status::Active);
})->with(['user', 'organization']);

it('conserva la historia: no se puede eliminar lo que tiene membresías', function (string $table): void {
    $membership = Membership::factory()->inactive()->create();

    expect(fn () => DB::table($table)->delete())->toThrow(QueryException::class)
        ->and(Membership::find($membership->id))->not->toBeNull();
})->with(['users', 'organizations']);

it('rechaza un estado desconocido en la base de datos', function (string $table): void {
    Membership::factory()->create();

    DB::table($table)->update(['status' => 'otro']);
})->with(['users', 'organizations', 'memberships'])->throws(QueryException::class);

it('trata como iguales los correos que solo difieren en mayúsculas o espacios', function (): void {
    $user = User::factory()->create(['email' => ' Persona@Example.com ']);
    expect($user->email)->toBe('persona@example.com');

    User::factory()->create(['email' => 'PERSONA@example.com']);
})->throws(UniqueConstraintViolationException::class);

it('no confunde correos que difieren en una tilde', function (): void {
    User::factory()->create(['email' => 'jose@example.com']);
    $other = User::factory()->create(['email' => 'josé@example.com']);

    expect(User::where('email', 'josé@example.com')->pluck('id')->all())->toBe([$other->id]);
});

it('no permite asignar el estado ni las relaciones de forma masiva', function (string $model, string $attribute): void {
    /** @var class-string<User|Organization|Membership> $model */
    expect(fn () => (new $model)->fill([$attribute => 'inactive']))->toThrow(MassAssignmentException::class);
})->with([
    [User::class, 'status'],
    [Organization::class, 'status'],
    [Membership::class, 'status'],
    [Membership::class, 'organization_id'],
    [Membership::class, 'user_id'],
]);
