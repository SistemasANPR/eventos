<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\EventLanding;
use App\Models\LandingVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LandingVersion> */
class LandingVersionFactory extends Factory
{
    protected $model = LandingVersion::class;

    /**
     * Versión de una landing; landing, evento y organización coinciden (lo exige la base). Acepta `organization_id`, `event_id` o
     * `event_landing_id` explícitos; sin ellos crea una landing nueva.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_landing_id' => fn (array $attributes): string => EventLanding::factory()->create(array_filter([
                'organization_id' => is_string($attributes['organization_id'] ?? null) ? $attributes['organization_id'] : null,
                'event_id' => is_string($attributes['event_id'] ?? null) ? $attributes['event_id'] : null,
            ]))->id,
            'landing_version' => 1,
            'kind' => LandingVersion::KIND_DRAFT,
            'blocks' => [],
        ];
    }

    /** Organización y evento salen de la landing, que es la fuente única. */
    public function configure(): static
    {
        return $this->afterMaking(function (LandingVersion $version): void {
            $landing = EventLanding::query()->withoutGlobalScopes()->findOrFail($version->event_landing_id);

            $version->organization_id ??= $landing->organization_id;
            $version->event_id ??= $landing->event_id;
        });
    }
}
