<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plan 040, F2 (ESQUEMA): campos por defecto del formulario de hospedajes. Añade a `lodgings` el logotipo (`logo_path`,
 * una ruta del disco `media`, nunca una URL), el sitio web, el teléfono, el correo y la categoría en estrellas
 * (`stars`, de 1 a 5, con restricción en la base). Todos son opcionales.
 *
 * Reversible: `down` quita las columnas, con lo que se pierde lo guardado en ellas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lodgings', function (Blueprint $table): void {
            $table->string('logo_path', 255)->nullable();
            $table->string('website_url', 2048)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 254)->nullable();
            $table->unsignedSmallInteger('stars')->nullable();
        });

        DB::statement('ALTER TABLE lodgings ADD CONSTRAINT lodgings_stars_range_check CHECK (stars IS NULL OR (stars >= 1 AND stars <= 5))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE lodgings DROP CONSTRAINT IF EXISTS lodgings_stars_range_check');

        Schema::table('lodgings', function (Blueprint $table): void {
            $table->dropColumn(['logo_path', 'website_url', 'phone', 'email', 'stars']);
        });
    }
};
