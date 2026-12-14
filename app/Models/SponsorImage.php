<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\SponsorImageFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una imagen de la galería de un patrocinador (plan 040, F1). `path` es una ruta del disco `media`, nunca una URL.
 * Sin `$fillable`: se crea y borra solo desde las Actions de patrocinador.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $event_id
 * @property string $sponsor_id
 * @property string $path
 * @property int $position
 */
class SponsorImage extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<SponsorImageFactory> */
    use HasFactory, HasUuids;

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    /** @return BelongsTo<Sponsor, $this> */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }
}
