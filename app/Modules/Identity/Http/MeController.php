<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Http\Responses\ApiResponse;
use App\Modules\Identity\Actions\ListActiveMemberships;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MeController
{
    public function __invoke(Request $request, ListActiveMemberships $memberships): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new ApiException(ErrorCode::Unauthenticated);
        }

        return ApiResponse::item([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'isPlatformAdmin' => $user->isPlatformAdministrator(),
            'memberships' => $memberships($user)->map(self::present(...))->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function present(Membership $membership): array
    {
        return [
            'id' => $membership->id,
            'organization' => [
                'id' => $membership->organization->id,
                'name' => $membership->organization->name,
            ],
            'role' => $membership->role->value,
            'permissions' => array_column($membership->role->permissions(), 'value'),
        ];
    }
}
