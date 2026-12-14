<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plan 040, F4 (ESQUEMA): campos recomendados de los formularios de patrocinadores y hospedajes. Son campos fijos que
 * nacen OCULTOS en cada evento (el equipo los activa en el editor del formulario) y respaldan columnas propias, todas
 * nulas, para poder validarlas (enlaces, fecha, lista de servicios) y protegerlas.
 *
 * - `sponsors`: redes sociales, video (enlace), logotipo en versión oscura (ruta del disco `media`), folleto PDF (ruta
 *   del disco `media`), autorización de uso de imagen y notas internas.
 * - `lodgings`: distancia a la sede, contacto de reservas, vigencia de la tarifa, servicios incluidos (lista de claves de
 *   una lista fija, en JSON), enlace de ubicación, política de cancelación, redes sociales y notas internas.
 *
 * Reversible: `down` quita las columnas (se pierde lo guardado en ellas). Los archivos no se borran del disco.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sponsors', function (Blueprint $table): void {
            $table->text('social_links')->nullable();
            $table->string('video_url', 2048)->nullable();
            $table->string('logo_dark_path', 255)->nullable();
            $table->string('brochure_path', 255)->nullable();
            $table->boolean('image_consent')->nullable();
            $table->text('internal_notes')->nullable();
        });

        Schema::table('lodgings', function (Blueprint $table): void {
            $table->string('distance', 120)->nullable();
            $table->string('booking_contact', 254)->nullable();
            $table->date('rate_valid_until')->nullable();
            $table->json('amenities')->nullable();
            $table->string('map_url', 2048)->nullable();
            $table->text('cancellation_policy')->nullable();
            $table->text('social_links')->nullable();
            $table->text('internal_notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('lodgings', function (Blueprint $table): void {
            $table->dropColumn(['distance', 'booking_contact', 'rate_valid_until', 'amenities', 'map_url', 'cancellation_policy', 'social_links', 'internal_notes']);
        });

        Schema::table('sponsors', function (Blueprint $table): void {
            $table->dropColumn(['social_links', 'video_url', 'logo_dark_path', 'brochure_path', 'image_consent', 'internal_notes']);
        });
    }
};
