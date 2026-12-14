<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\LandingTemplate;
use App\Models\Organization;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<LandingTemplate> */
class LandingTemplateFactory extends Factory
{
    protected $model = LandingTemplate::class;

    /**
     * Plantilla de una sección de texto. Acepta `organization_id` explícito; sin él usa la organización en contexto o crea una.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => fn (): string => CurrentOrganization::has() ? CurrentOrganization::id() : Organization::factory()->create()->id,
            'name' => 'Plantilla '.fake()->unique()->word(),
            'scope' => LandingTemplate::SCOPE_SECTION,
            'blocks' => [['id' => (string) Str::uuid(), 'type' => 'rich_text', 'html' => ['es' => '<p>Texto</p>'], 'width' => 'narrow']],
        ];
    }
}
