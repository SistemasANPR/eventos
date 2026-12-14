<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Editor del formulario de hospedajes y de patrocinadores (plan 030, DA-8, F5): la misma tabla de preguntas guarda ahora
 * también los AJUSTES de los campos fijos del módulo (nombre, nivel, sitio web, logotipo, orden…), para que un solo orden,
 * una sola lista y una sola pantalla de edición gobiernen todo el formulario.
 *
 * - `fixed_key`: identifica un campo fijo (`name`, `sponsor_category_id`…); nulo en una pregunta propia. Una fila fija
 *   solo existe cuando alguien cambió algo del campo; mientras no exista, el campo tiene su etiqueta, su ayuda, su
 *   obligatoriedad y su lugar de siempre (así lo ya guardado no cambia de aspecto).
 * - `visible`: si el campo se muestra en el formulario (un campo oculto no se pide ni se guarda).
 * - `texts`: etiqueta y ayuda por idioma del evento (`{"label": {"es": …}, "help": {"es": …}}`). `label` sigue siendo el
 *   título de la pregunta en el idioma base; en un campo fijo es nulo si conserva el texto por defecto.
 *
 * Las preguntas ya creadas no cambian (siguen visibles, sin `fixed_key` ni textos). `down` borra las filas fijas y
 * devuelve la tabla a su forma anterior.
 */
return new class extends Migration
{
    /** Campos fijos de cada módulo (`FormFields`): lo que se desplazan las preguntas ya creadas. */
    private const SPONSOR_FIXED = 5;

    private const LODGING_FIXED = 7;

    public function up(): void
    {
        Schema::table('extra_field_definitions', function (Blueprint $table): void {
            $table->string('fixed_key', 40)->nullable()->after('scope');
            $table->boolean('visible')->default(true)->after('required');
            $table->json('texts')->nullable()->after('config');
        });

        DB::statement('ALTER TABLE extra_field_definitions DROP CONSTRAINT extra_field_definitions_label_not_blank_check');
        DB::statement('ALTER TABLE extra_field_definitions ALTER COLUMN label DROP NOT NULL');
        DB::statement('ALTER TABLE extra_field_definitions ADD CONSTRAINT extra_field_definitions_label_not_blank_check CHECK (label IS NULL OR btrim(label) <> \'\')');
        // Una pregunta propia siempre tiene título; un campo fijo puede conservar el texto por defecto (etiqueta nula).
        DB::statement('ALTER TABLE extra_field_definitions ADD CONSTRAINT extra_field_definitions_label_required_check CHECK (fixed_key IS NOT NULL OR label IS NOT NULL)');
        DB::statement('CREATE UNIQUE INDEX extra_field_definitions_fixed_key_unique ON extra_field_definitions (event_id, scope, fixed_key) WHERE fixed_key IS NOT NULL');

        // Las preguntas ya creadas ocupaban desde la posición 1: pasan después de los campos fijos del módulo (5 en patrocinadores, 7 en hospedajes), como siempre se han visto.
        Organization::query()->each(function (Organization $organization): void {
            CurrentOrganization::run($organization, function (): void {
                DB::table('extra_field_definitions')->where('scope', 'sponsor')->increment('position', self::SPONSOR_FIXED);
                DB::table('extra_field_definitions')->where('scope', 'lodging')->increment('position', self::LODGING_FIXED);
            });
        });
    }

    public function down(): void
    {
        Organization::query()->each(function (Organization $organization): void {
            CurrentOrganization::run($organization, function (): void {
                DB::table('extra_field_definitions')->whereNotNull('fixed_key')->delete();
                // Nunca por debajo de 1 (lo exige la tabla): una pregunta pudo moverse antes de un campo fijo.
                DB::update("UPDATE extra_field_definitions SET position = GREATEST(position - ?, 1) WHERE scope = 'sponsor'", [self::SPONSOR_FIXED]);
                DB::update("UPDATE extra_field_definitions SET position = GREATEST(position - ?, 1) WHERE scope = 'lodging'", [self::LODGING_FIXED]);
            });
        });

        DB::statement('DROP INDEX IF EXISTS extra_field_definitions_fixed_key_unique');
        DB::statement('ALTER TABLE extra_field_definitions DROP CONSTRAINT IF EXISTS extra_field_definitions_label_required_check');
        DB::statement('ALTER TABLE extra_field_definitions DROP CONSTRAINT extra_field_definitions_label_not_blank_check');
        DB::statement('ALTER TABLE extra_field_definitions ALTER COLUMN label SET NOT NULL');
        DB::statement('ALTER TABLE extra_field_definitions ADD CONSTRAINT extra_field_definitions_label_not_blank_check CHECK (btrim(label) <> \'\')');

        Schema::table('extra_field_definitions', function (Blueprint $table): void {
            $table->dropColumn(['fixed_key', 'visible', 'texts']);
        });
    }
};
