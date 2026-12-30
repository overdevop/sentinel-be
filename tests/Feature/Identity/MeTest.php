<?php

declare(strict_types=1);

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Database\Factories\Identity\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Browser;

uses(RefreshDatabase::class);

function signedIn(User $user): Browser
{
    $browser = new Browser;
    $browser->login($user->email, UserFactory::PASSWORD)->assertNoContent();

    return $browser;
}

/*
 * Redocly comprueba en CI que cada ejemplo cumple el esquema. Aquí se crean sus mismos datos y se exige una
 * respuesta idéntica, por lo que la respuesta real también lo cumple.
 */
it('responde exactamente como el ejemplo del contrato', function (string $fixture): void {
    /** @var array{value: array{data: array{id: string, name: string, email: string, isPlatformAdmin: bool, memberships: list<array{id: string, organization: array{id: string, name: string}, role: string}>}}} $example */
    $example = json_decode((string) file_get_contents(base_path("docs/fixtures/{$fixture}.json")), true);
    $me = $example['value']['data'];
    $factory = User::factory()->withPassword();
    $user = ($me['isPlatformAdmin'] ? $factory->platformAdministrator() : $factory)
        ->create(['id' => $me['id'], 'name' => $me['name'], 'email' => $me['email']]);

    // En orden inverso, para comprobar que la respuesta tiene un orden propio.
    foreach (array_reverse($me['memberships']) as $membership) {
        Membership::factory()->for($user)->for(Organization::factory()->create($membership['organization']))
            ->role(Role::from($membership['role']))->create(['id' => $membership['id']]);
    }

    $response = signedIn($user)->get('/api/v1/me')->assertOk();

    expect($response->json())->toBe($example['value'])
        ->and($response->getContent())->toContain('"meta":{}');
})->with(['me-organization-admin', 'me-multiple-organizations', 'me-platform-admin', 'me-without-memberships']);

it('usa identificadores válidos en los ejemplos del contrato', function (): void {
    $invalid = [];

    foreach (glob(base_path('docs/fixtures/*.json')) ?: [] as $file) {
        preg_match_all('/"(?!requestId)\w*[iI]d": "([^"]*)"/', (string) file_get_contents($file), $matches);
        $invalid = [...$invalid, ...array_filter($matches[1], fn (string $id): bool => ! Str::isUlid($id))];
    }

    expect($invalid)->toBe([]);
});

it('incluye solo las membresías propias y activas', function (): void {
    $user = User::factory()->withPassword()->create();
    $visible = Membership::factory()->for($user)->create();
    Membership::factory()->for($user)->inactive()->create();
    Membership::factory()->for($user)->for(Organization::factory()->inactive())->create();
    // Otra persona de la misma organización.
    Membership::factory()->create(['organization_id' => $visible->organization_id]);

    $response = signedIn($user)->get('/api/v1/me')->assertOk();

    expect($response->json('data.memberships.*.id'))->toBe([$visible->id]);
});

it('refleja en la siguiente solicitud un cambio de rol o de estado', function (): void {
    $user = User::factory()->withPassword()->create();
    $membership = Membership::factory()->for($user)->role(Role::OrganizationAdmin)->create();
    $browser = signedIn($user);

    $membership->role = Role::TechLead;
    $membership->save();
    expect($browser->get('/api/v1/me')->json('data.memberships.0.role'))->toBe('tech_lead');

    $membership->status = Status::Inactive;
    $membership->save();
    expect($browser->get('/api/v1/me')->json('data.memberships'))->toBe([]);
});

it('no necesita una organización ni la tiene en cuenta', function (): void {
    $user = User::factory()->withPassword()->create();

    signedIn($user)->get('/api/v1/me', ['X-Organization-Id' => 'no-valida'])->assertOk();
});

it('responde 401 sin sesión, con el formato común', function (): void {
    $response = (new Browser)->get('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');

    expect(array_keys($response->json('error')))->toBe(['code', 'message', 'requestId', 'details']);
});

it('no expone datos sensibles ni permite guardar la respuesta', function (): void {
    $user = User::factory()->withPassword()->create();

    $response = signedIn($user)->get('/api/v1/me');

    foreach (['password', 'argon2', (string) $user->password] as $secret) {
        expect($response->getContent())->not->toContain($secret);
    }

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('no hace más consultas al aumentar las organizaciones', function (): void {
    $user = User::factory()->withPassword()->create();
    Membership::factory()->for($user)->create();
    $browser = signedIn($user);
    $count = function () use ($browser): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $browser->get('/api/v1/me')->assertOk();

        return count(DB::getQueryLog());
    };
    $before = $count();
    Membership::factory()->for($user)->count(4)->create();

    expect($count())->toBe($before);
});
