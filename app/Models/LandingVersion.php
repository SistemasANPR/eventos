<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\LandingVersionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una versión del historial de una landing (plan 038, F5, DA-13): la foto de los bloques al publicar (`published`), al guardar el
 * borrador (`draft`) o justo antes de restaurar otra (`restore`). Solo se agregan y se podan (últimas 30 por landing); nunca se
 * editan. La crea `RecordLandingVersion`; sin `$fillable`.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $event_id
 * @property string $event_landing_id
 * @property int $landing_version
 * @property string $kind
 * @property list<array<string, mixed>> $blocks
 * @property string|null $created_by
 * @property Carbon|null $created_at
 */
class LandingVersion extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<LandingVersionFactory> */
    use HasFactory, HasUuids;

    public const UPDATED_AT = null;

    public const KIND_PUBLISHED = 'published';

    public const KIND_DRAFT = 'draft';

    public const KIND_RESTORE = 'restore';

    /** Versiones que se conservan por landing. */
    public const KEEP = 30;

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['blocks' => 'array', 'landing_version' => 'integer'];
    }

    /** @return BelongsTo<EventLanding, $this> */
    public function landing(): BelongsTo
    {
        return $this->belongsTo(EventLanding::class, 'event_landing_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
