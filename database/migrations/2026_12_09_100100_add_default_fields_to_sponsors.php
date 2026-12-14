<?php

declare(strict_types=1);

use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plan 040, F1 (ESQUEMA): campos por defecto del formulario de patrocinadores. Añade a `sponsors` la descripción, el
 * nombre del representante, su teléfono y su correo (todos opcionales) y crea `sponsor_images`, la galería de
 * imágenes de un patrocinador (como `lodging_images`: `path` es una ruta del disco `media`, nunca una URL; borrar el
 * patrocinador borra sus filas en cascada y los archivos los borra la Action).
 *
 * Reversible: `down` quita la tabla y las columnas, con lo que se pierde lo guardado en ellas; las rutas de la galería
 * quedan sin fila que las localice (la migración de datos de la F3 las pasa de vuelta a `extra_fields` al revertir).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sponsors', function (Blueprint $table): void {
            $table->text('description')->nullable();
            $table->string('contact_name', 160)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 254)->nullable();
        });

        Schema::create('sponsor_images', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->uuid('event_id');
            $table->uuid('sponsor_id');
            $table->string('path', 255);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->foreign(['event_id', 'organization_id'])
                ->references(['id', 'organization_id'])->on('events')->restrictOnDelete();
            $table->foreign(['sponsor_id', 'organization_id'])
                ->references(['id', 'organization_id'])->on('sponsors')->cascadeOnDelete();
            $table->index(['sponsor_id', 'position']);
        });

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER sponsor_images_organization_id_immutable
            BEFORE UPDATE OF organization_id ON sponsor_images
            FOR EACH ROW EXECUTE FUNCTION prevent_organization_id_change()
            SQL);
        RowLevelSecurity::enable('sponsor_images');
    }

    public function down(): void
    {
        RowLevelSecurity::disable('sponsor_images');
        Schema::dropIfExists('sponsor_images');

        Schema::table('sponsors', function (Blueprint $table): void {
            $table->dropColumn(['description', 'contact_name', 'phone', 'email']);
        });
    }
};
