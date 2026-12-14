<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Páginas públicas de patrocinadores y de hospedajes (plan 041, F0): `event_landings` gana `page` (`sponsors` o `lodgings`).
 * `NULL` sigue siendo la landing del evento (sin `call_id`) o la de una convocatoria (con `call_id`); una página no tiene
 * convocatoria (`CHECK`); `show_directory` (por defecto sí) dice si debajo de la landing se muestra el directorio. Las filas que ya existen no cambian. La unicidad pasa a: una landing del evento por evento, una por
 * convocatoria y una por página y evento (índices parciales). Reversible: al volver atrás se quitan las páginas (con sus
 * imágenes e historial, que no caben en el esquema anterior).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_landings', function (Blueprint $table): void {
            $table->string('page', 20)->nullable()->after('call_id');
            // Solo cuenta en las páginas: si debajo de la landing se muestra el directorio de registrados (plan 041, DA-3).
            $table->boolean('show_directory')->default(true)->after('page');
        });

        DB::statement("ALTER TABLE event_landings ADD CONSTRAINT event_landings_page_check CHECK (page IS NULL OR page IN ('sponsors', 'lodgings'))");
        DB::statement('ALTER TABLE event_landings ADD CONSTRAINT event_landings_page_without_call_check CHECK (page IS NULL OR call_id IS NULL)');

        DB::statement('DROP INDEX IF EXISTS event_landings_event_only_unique');
        DB::statement('CREATE UNIQUE INDEX event_landings_event_only_unique ON event_landings (event_id) WHERE call_id IS NULL AND page IS NULL');
        DB::statement('CREATE UNIQUE INDEX event_landings_page_unique ON event_landings (event_id, page) WHERE page IS NOT NULL');
    }

    public function down(): void
    {
        $pages = DB::table('event_landings')->whereNotNull('page')->select('id');

        DB::table('landing_versions')->whereIn('event_landing_id', $pages)->delete();
        DB::table('landing_images')->whereIn('event_landing_id', $pages)->delete();
        DB::table('event_landings')->whereNotNull('page')->delete();

        DB::statement('DROP INDEX IF EXISTS event_landings_page_unique');
        DB::statement('DROP INDEX IF EXISTS event_landings_event_only_unique');
        DB::statement('CREATE UNIQUE INDEX event_landings_event_only_unique ON event_landings (event_id) WHERE call_id IS NULL');

        DB::statement('ALTER TABLE event_landings DROP CONSTRAINT IF EXISTS event_landings_page_without_call_check');
        DB::statement('ALTER TABLE event_landings DROP CONSTRAINT IF EXISTS event_landings_page_check');

        Schema::table('event_landings', function (Blueprint $table): void {
            $table->dropColumn(['page', 'show_directory']);
        });
    }
};
