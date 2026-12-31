<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Http\Responses\ApiResponse;
use App\Modules\Identity\Actions\ActivationLink;
use App\Modules\Identity\Actions\CreateUser;
use App\Modules\Identity\Actions\IssueActivationLink;
use App\Modules\Identity\Actions\UpdateUser;
use App\Modules\Identity\Contracts\AuditActor;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/** Usuarios de toda la plataforma. Sus rutas exigen ser administrador de plataforma. */
final class PlatformUserController
{
    public function index(ListUsersRequest $request): JsonResponse
    {
        $pattern = $request->pattern();
        $status = $request->enum('status', Status::class);

        $users = User::query()
            ->with('platformAdministrator')
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            // El correo se guarda en minúsculas y se compara tal cual.
            ->when($pattern !== null, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', (string) $pattern)
                ->orWhereLike('email', Str::lower((string) $pattern))))
            ->orderBy('id')
            ->cursorPaginate($request->limit(), cursor: $request->position());

        return ApiResponse::page($users, self::present(...));
    }

    public function show(string $userId): JsonResponse
    {
        return ApiResponse::item(self::present(User::query()->find($userId) ?? throw new ApiException(ErrorCode::NotFound)));
    }

    public function store(CreateUserRequest $request, CreateUser $create, AuditActor $actor): JsonResponse
    {
        /** @var array{name: string, email: string} $data */
        $data = $request->validated();
        [$user, $link] = $create($data['name'], $data['email'], $actor);

        return ApiResponse::item(['user' => self::present($user), 'activation' => self::presentLink($link)], 201);
    }

    public function update(UpdateUserRequest $request, UpdateUser $update, AuditActor $actor, string $userId): JsonResponse
    {
        /** @var array{name?: string, email?: string, status?: string} $data */
        $data = $request->validated();

        return ApiResponse::item(self::present($update($userId, $data, $actor)));
    }

    public function createActivationLink(IssueActivationLink $issue, AuditActor $actor, string $userId): JsonResponse
    {
        return ApiResponse::item(self::presentLink($issue($userId, $actor)), 201);
    }

    /** @return array<string, mixed> */
    private static function present(User $user): array
    {
        $user->loadMissing('platformAdministrator');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status->value,
            'isPlatformAdmin' => $user->platformAdministrator !== null,
            'activatedAt' => $user->activated_at,
            'createdAt' => $user->created_at,
        ];
    }

    /** @return array<string, mixed> */
    private static function presentLink(ActivationLink $link): array
    {
        return ['url' => $link->url, 'expiresAt' => $link->expiresAt];
    }
}
