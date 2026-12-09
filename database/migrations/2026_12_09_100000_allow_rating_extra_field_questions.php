<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Plan 040, F0: el tipo de pregunta «calificación con estrellas» (`rating`) se acepta en `extra_field_definitions`.
 * Solo cambia la restricción del tipo; no toca datos. Al revertir, las preguntas de tipo `rating` se retiran (la
 * restricción anterior no las admite) y sus respuestas, que quedan sin pregunta en `extra_fields`, se ignoran.
 */
return new class extends Migration
{
    private const BEFORE = "'short_text', 'long_text', 'number', 'date', 'checkbox', 'single_choice', 'multiple_choice', 'photo', 'file'";

    public function up(): void
    {
        DB::statement('ALTER TABLE extra_field_definitions DROP CONSTRAINT extra_field_definitions_type_check');
        DB::statement('ALTER TABLE extra_field_definitions ADD CONSTRAINT extra_field_definitions_type_check CHECK (type IN ('.self::BEFORE.", 'rating'))");
    }

    public function down(): void
    {
        DB::table('extra_field_definitions')->where('type', 'rating')->delete();
        DB::statement('ALTER TABLE extra_field_definitions DROP CONSTRAINT extra_field_definitions_type_check');
        DB::statement('ALTER TABLE extra_field_definitions ADD CONSTRAINT extra_field_definitions_type_check CHECK (type IN ('.self::BEFORE.'))');
    }
};
