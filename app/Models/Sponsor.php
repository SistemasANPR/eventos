<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\SponsorFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Patrocinador de un evento (plan 030, DA-1). Sin `$fillable`: se crea y edita solo desde las Actions.
 * `logo_path` es una ruta del disco `media`, nunca una URL.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $event_id
 * @property string $name
 * @property string|null $sponsor_category_id
 * @property string|null $website_url
 * @property string|null $logo_path
 * @property string|null $description
 * @property string|null $contact_name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $social_links
 * @property string|null $video_url
 * @property string|null $logo_dark_path
 * @property string|null $brochure_path folleto PDF (ruta del disco `media`)
 * @property bool|null $image_consent autorización de uso de imagen
 * @property string|null $internal_notes notas internas (nunca públicas)
 * @property int $position
 * @property array<string, string|array{path: string}>|null $extra_fields respuestas a las preguntas del evento: id de la pregunta => texto o {path} de la foto
 */
class Sponsor extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<SponsorFactory> */
    use HasFactory, HasUuids;

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['extra_fields' => 'array', 'image_consent' => 'boolean'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Galería del patrocinador, en su orden (plan 040, F1).
     *
     * @return HasMany<SponsorImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(SponsorImage::class)->orderBy('position');
    }

    /**
     * Su nivel: la categoría de patrocinador del evento (plan 030, DA-6); puede no tener.
     *
     * @return BelongsTo<SponsorCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(SponsorCategory::class, 'sponsor_category_id');
    }
}
