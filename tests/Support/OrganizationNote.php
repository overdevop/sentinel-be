<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Identity\Contracts\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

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
}
