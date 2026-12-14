<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Support\Tenancy\CurrentOrganization;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Plan 040, F3 (DATOS): las preguntas propias que los eventos ya crearon para lo que ahora son campos fijos pasan a
 * ellos. Se reconocen por la etiqueta normalizada (sin mayúsculas, tildes ni espacios sobrantes) y el tipo, con una
 * LISTA CERRADA (`TARGETS`); cualquier otra pregunta no se toca (CA-040-9).
 *
 * Por evento y módulo, una pregunta se mueve solo si TODOS sus valores caben en su campo fijo (largo máximo, campo aún
 * vacío, hueco en la galería). Si uno no cabe, la pregunta y sus respuestas se quedan como están: no se pierde nada
 * (CA-040-8). Al moverla se retira la respuesta de `extra_fields` y la definición propia.
 *
 * Reversible (CA-040-10): `extra_field_moves` guarda la definición retirada y, por registro, el valor original y
 * dónde quedó. `down` recrea la definición, devuelve cada valor a `extra_fields` y vacía el campo fijo si todavía
 * conserva ese valor (si alguien lo cambió después, se respeta). Los archivos nunca se mueven ni se borran: solo
 * cambia quién los referencia.
 */
return new class extends Migration
{
    /** Etiquetas (normalizadas) por campo fijo de destino, para cada módulo; lista cerrada del plan 040, DA-2. */
    private const TARGETS = [
        'sponsor' => [
            'description' => ['kind' => 'text', 'max' => 2000, 'labels' => ['acerca del patrocinador', 'descripcion']],
            'contact_name' => ['kind' => 'text', 'max' => 160, 'labels' => ['representante']],
            'phone' => ['kind' => 'text', 'max' => 40, 'labels' => ['telefono']],
            'email' => ['kind' => 'text', 'max' => 254, 'labels' => ['correo electronico', 'correo']],
            'website_url' => ['kind' => 'text', 'max' => 2048, 'labels' => ['paginas web', 'pagina web', 'sitio web']],
            'logo_path' => ['kind' => 'logo', 'labels' => ['logotipo', 'logo']],
            'images' => ['kind' => 'gallery', 'labels' => ['galeria']],
        ],
        'lodging' => [
            'description' => ['kind' => 'text', 'max' => 2000, 'labels' => ['descripcion']],
            'phone' => ['kind' => 'text', 'max' => 40, 'labels' => ['telefono']],
            'email' => ['kind' => 'text', 'max' => 254, 'labels' => ['correo electronico', 'correo']],
            'website_url' => ['kind' => 'text', 'max' => 2048, 'labels' => ['paginas web', 'pagina web', 'sitio web']],
            'logo_path' => ['kind' => 'logo', 'labels' => ['logotipo', 'logo']],
            'images' => ['kind' => 'gallery', 'labels' => ['galeria']],
        ],
    ];

    private const TABLES = [
        'sponsor' => ['table' => 'sponsors', 'images' => 'sponsor_images', 'fk' => 'sponsor_id'],
        'lodging' => ['table' => 'lodgings', 'images' => 'lodging_images', 'fk' => 'lodging_id'],
    ];

    private const MAX_IMAGES = 10;

    public function up(): void
    {
        Schema::create('extra_field_moves', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('scope', 20);
            $table->string('target', 20);
            $table->json('definition');
            $table->json('moves');
            $table->timestamps();
        });
        RowLevelSecurity::enable('extra_field_moves');

        Organization::query()->each(function (Organization $organization): void {
            CurrentOrganization::run($organization, function (): void {
                foreach (array_keys(self::TARGETS) as $scope) {
                    $this->moveScope($scope);
                }
            });
        });
    }

    public function down(): void
    {
        Organization::query()->each(function (Organization $organization): void {
            CurrentOrganization::run($organization, function (): void {
                foreach (DB::table('extra_field_moves')->get() as $row) {
                    $this->restore($row);
                }
            });
        });

        RowLevelSecurity::disable('extra_field_moves');
        Schema::dropIfExists('extra_field_moves');
    }

    private function moveScope(string $scope): void
    {
        $tables = self::TABLES[$scope];
        $definitions = DB::table('extra_field_definitions')->where('scope', $scope)->whereNull('fixed_key')->orderBy('position')->get();
        $taken = [];

        foreach ($definitions as $definition) {
            $target = $this->targetOf($scope, $definition);

            // Si un evento tiene dos preguntas para el mismo campo, solo se mueve la primera.
            if ($target === null || isset($taken[$definition->event_id.'|'.$target])) {
                continue;
            }

            $taken[$definition->event_id.'|'.$target] = true;
            $this->moveDefinition($scope, $tables, $definition, $target);
        }
    }

    private function targetOf(string $scope, object $definition): ?string
    {
        $label = $this->normalize((string) $definition->label);

        foreach (self::TARGETS[$scope] as $target => $spec) {
            $typeFits = $spec['kind'] === 'text'
                ? in_array($definition->type, ['short_text', 'long_text'], true)
                : $definition->type === 'photo';

            if ($typeFits && in_array($label, $spec['labels'], true)) {
                return $target;
            }
        }

        return null;
    }

    private function normalize(string $label): string
    {
        return trim((string) preg_replace('/\s+/', ' ', rtrim(Str::ascii(mb_strtolower(trim($label))), ':')));
    }

    /** @param  array{table: string, images: string, fk: string}  $tables */
    private function moveDefinition(string $scope, array $tables, object $definition, string $target): void
    {
        $spec = self::TARGETS[$scope][$target];
        $plan = [];

        $records = DB::table($tables['table'])->where('event_id', $definition->event_id)->whereNotNull('extra_fields')->get();

        foreach ($records as $record) {
            $answers = json_decode((string) $record->extra_fields, true);

            if (! is_array($answers) || ! array_key_exists($definition->id, $answers)) {
                continue;
            }

            $value = $answers[$definition->id];
            $move = $this->movement($tables, $record, $spec, $target, $value);

            // Un valor que no cabe deja la pregunta como está: nada se pierde.
            if ($move === null) {
                return;
            }

            $plan[] = ['record' => $record, 'answers' => $answers, 'value' => $value, 'move' => $move];
        }

        DB::transaction(function () use ($definition, $scope, $target, $tables, $plan): void {
            $moves = [];

            foreach ($plan as $item) {
                $record = $item['record'];
                $answers = $item['answers'];
                unset($answers[$definition->id]);
                $entry = ['record_id' => $record->id, 'value' => $item['value']];

                if ($item['move']['kind'] === 'gallery') {
                    $entry['image_id'] = (string) Str::uuid();
                    DB::table($tables['images'])->insert([
                        'id' => $entry['image_id'],
                        'organization_id' => $record->organization_id,
                        'event_id' => $record->event_id,
                        $tables['fk'] => $record->id,
                        'path' => $item['move']['path'],
                        'position' => ((int) DB::table($tables['images'])->where($tables['fk'], $record->id)->max('position')) + 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $update = [];
                } else {
                    $update = [$target => $item['move']['value']];
                }

                DB::table($tables['table'])->where('id', $record->id)->update([
                    ...$update,
                    'extra_fields' => $answers === [] ? null : json_encode($answers, JSON_THROW_ON_ERROR),
                ]);
                $moves[] = $entry;
            }

            DB::table('extra_field_moves')->insert([
                'id' => (string) Str::uuid(),
                'organization_id' => $definition->organization_id,
                'scope' => $scope,
                'target' => $target,
                'definition' => json_encode($definition, JSON_THROW_ON_ERROR),
                'moves' => json_encode($moves, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('extra_field_definitions')->where('id', $definition->id)->delete();
        });
    }

    /**
     * Qué se haría con ese valor, o nulo si no cabe en el campo fijo.
     *
     * @param  array<string, mixed>  $tables
     * @param  array<string, mixed>  $spec
     * @return array{kind: string, value?: string, path?: string}|null
     */
    private function movement(array $tables, object $record, array $spec, string $target, mixed $value): ?array
    {
        if ($spec['kind'] === 'text') {
            $text = is_string($value) ? trim($value) : null;

            if ($text === null || $text === '' || mb_strlen($text) > $spec['max'] || ($record->{$target} ?? null) !== null && $record->{$target} !== '') {
                return null;
            }

            return ['kind' => 'text', 'value' => $text];
        }

        $path = is_array($value) && is_string($value['path'] ?? null) && $value['path'] !== '' ? $value['path'] : null;

        if ($path === null) {
            return null;
        }

        if ($spec['kind'] === 'logo') {
            return ($record->logo_path ?? null) === null ? ['kind' => 'logo', 'value' => $path] : null;
        }

        return DB::table($tables['images'])->where($tables['fk'], $record->id)->count() < self::MAX_IMAGES ? ['kind' => 'gallery', 'path' => $path] : null;
    }

    private function restore(object $row): void
    {
        $definition = json_decode((string) $row->definition, true);
        $moves = json_decode((string) $row->moves, true);
        $tables = self::TABLES[$row->scope];
        $spec = self::TARGETS[$row->scope][$row->target];

        if (! is_array($definition) || ! is_array($moves)) {
            return;
        }

        DB::transaction(function () use ($definition, $moves, $tables, $spec, $row): void {
            foreach (['config', 'texts'] as $json) {
                if (is_array($definition[$json] ?? null)) {
                    $definition[$json] = json_encode($definition[$json], JSON_THROW_ON_ERROR);
                }
            }

            if (! DB::table('extra_field_definitions')->where('id', $definition['id'])->exists()) {
                DB::table('extra_field_definitions')->insert($definition);
            }

            foreach ($moves as $move) {
                $record = DB::table($tables['table'])->where('id', $move['record_id'])->first();

                if ($record === null) {
                    continue;
                }

                $answers = json_decode((string) ($record->extra_fields ?? 'null'), true);
                $answers = is_array($answers) ? $answers : [];
                $answers[$definition['id']] = $move['value'];
                $update = ['extra_fields' => json_encode($answers, JSON_THROW_ON_ERROR)];

                if ($spec['kind'] === 'gallery') {
                    DB::table($tables['images'])->where('id', $move['image_id'] ?? null)->delete();
                } else {
                    $stored = $spec['kind'] === 'logo' ? ($move['value']['path'] ?? null) : (is_string($move['value']) ? trim($move['value']) : null);

                    // Si el campo fijo cambió después de la migración, se respeta lo nuevo.
                    if (($record->{$row->target} ?? null) === $stored) {
                        $update[$row->target] = null;
                    }
                }

                DB::table($tables['table'])->where('id', $record->id)->update($update);
            }

            DB::table('extra_field_moves')->where('id', $row->id)->delete();
        });
    }
};
