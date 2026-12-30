<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Identity\Contracts\BelongsToOrganization;
use App\Modules\Identity\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Recurso ficticio de una organización. Solo existe en las pruebas.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $text
 * @property int $position
 */
final class OrganizationNote extends Model
{
    use BelongsToOrganization, HasUlids;

    public $timestamps = false;

    protected $fillable = ['text'];

    /** @return HasMany<self, $this> */
    public function samePosition(): HasMany
    {
        return $this->hasMany(self::class, 'position', 'position');
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsToMany<self, $this> */
    public function throughOrganization(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'organizations', 'id', 'id', 'organization_id', 'organization_id');
    }
}
