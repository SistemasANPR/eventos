<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\LandingTemplateFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Plantilla guardada del constructor de landings (plan 038, F5, DA-12): una sección (`scope = section`) o una landing completa
 * (`landing`) que la organización reutiliza en sus eventos. `blocks` es el árbol ya validado, sin imágenes ni referencias propias de
 * un evento. La crea `SaveLandingTemplate`; sin `$fillable`.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property string $scope
 * @property list<array<string, mixed>> $blocks
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LandingTemplate extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<LandingTemplateFactory> */
    use HasFactory, HasUuids;

    public const SCOPE_SECTION = 'section';

    public const SCOPE_LANDING = 'landing';

    /** Tope de plantillas por organización y de longitud del nombre. */
    public const MAX_PER_ORGANIZATION = 50;

    public const MAX_NAME_LENGTH = 80;

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['blocks' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
