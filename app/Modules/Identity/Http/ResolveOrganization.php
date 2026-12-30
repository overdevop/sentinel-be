<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Modules\Identity\Contracts\OrganizationContext;
use App\Modules\Identity\CurrentMembership;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Organization;
use App\Modules\Identity\Models\Status;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Establece la organización indicada en X-Organization-Id, solo si la membresía y la organización están activas.
 *
 * Se consulta en cada solicitud, para que un acceso retirado deje de funcionar de inmediato (docs/adr/0003).
 */
final class ResolveOrganization
{
    private const string HEADER = 'X-Organization-Id';

    public function __construct(
        private readonly OrganizationContext $context,
        private readonly CurrentMembership $current,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? throw new ApiException(ErrorCode::Unauthenticated);
        $membership = $this->activeMembership($user, $this->requestedOrganization($request));
        $this->context->enter($membership->organization_id);
        $this->current->set($membership->organization_id, $membership->role);

        return $next($request);
    }

    private function requestedOrganization(Request $request): string
    {
        $id = $request->header(self::HEADER) ?? '';

        if (preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/D', $id) !== 1) {
            throw ValidationException::withMessages([self::HEADER => 'Indica una organización válida.']);
        }

        return $id;
    }

    /** La respuesta no distingue entre una organización inexistente, ajena o inactiva y una membresía inactiva. */
    private function activeMembership(Authenticatable $user, string $organizationId): Membership
    {
        return Membership::query()
            ->where('user_id', $user->getAuthIdentifier())
            ->where('organization_id', $organizationId)
            ->where('status', Status::Active)
            ->whereHas('organization', fn (Builder $query) => $query->where('status', Status::Active))
            ->first() ?? throw new ApiException(ErrorCode::OrganizationAccessDenied);
    }
}
