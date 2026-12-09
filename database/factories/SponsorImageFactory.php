<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Sponsor;
use App\Models\SponsorImage;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<SponsorImage> */
class SponsorImageFactory extends Factory
{
    protected $model = SponsorImage::class;

    /**
     * Imagen, patrocinador y evento comparten organización (lo exige la base). Acepta `organization_id` o
     * `sponsor_id` explícitos; sin ellos usa la organización en contexto (o crea una) y un patrocinador nuevo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => function (array $attributes): string {
                if (is_string($attributes['sponsor_id'] ?? null)) {
                    return (string) Sponsor::query()->withoutGlobalScopes()->whereKey($attributes['sponsor_id'])->value('organization_id');
                }

                return CurrentOrganization::has()
                    ? CurrentOrganization::id()
                    : Organization::factory()->create()->id;
            },
            'sponsor_id' => fn (array $attributes): string => Sponsor::factory()
                ->create(['organization_id' => $attributes['organization_id']])
                ->id,
            'event_id' => fn (array $attributes): string => (string) Sponsor::query()->withoutGlobalScopes()
                ->whereKey($attributes['sponsor_id'])
                ->value('event_id'),
            'path' => fn (array $attributes): string => "organizations/{$attributes['organization_id']}/events/{$attributes['event_id']}/media/sponsor_image/".Str::uuid().'.png',
            'position' => 1,
        ];
    }
}
