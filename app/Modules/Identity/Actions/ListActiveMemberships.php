<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Status;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Collection;

final class ListActiveMemberships
{
    /**
     * Membresías que dan acceso, ordenadas por el nombre de la organización.
     *
     * Las inactivas se omiten: no se informa a la persona de que existen.
     *
     * @return Collection<int, Membership>
     */
    public function __invoke(User $user): Collection
    {
        return Membership::query()
            ->with('organization')
            ->where('user_id', $user->id)
            ->where('status', Status::Active)
            ->get()
            ->filter(fn (Membership $membership): bool => $membership->organization->status === Status::Active)
            ->sortBy([
                fn (Membership $a, Membership $b): int => strnatcasecmp($a->organization->name, $b->organization->name),
                fn (Membership $a, Membership $b): int => strcmp($a->id, $b->id),
            ])
            ->values();
    }
}
