<?php

declare(strict_types=1);

use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plantillas guardadas del constructor de landings (plan 038, F5, DA-12): una sección o una landing completa que la organización
 * reutiliza en cualquiera de sus eventos. Ámbito: **organización** (no pertenece a un evento). El contenido es el árbol de bloques ya
 * validado por `LandingBlocks` y sin imágenes ni referencias propias de un evento (`SaveLandingTemplate`); la base solo garantiza que
 * sea un arreglo y su tamaño.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->string('scope', 10);
            $table->jsonb('blocks');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
        });

        DB::statement("ALTER TABLE landing_templates ADD CONSTRAINT landing_templates_scope_check CHECK (scope IN ('section', 'landing'))");
        DB::statement("ALTER TABLE landing_templates ADD CONSTRAINT landing_templates_blocks_check CHECK (jsonb_typeof(blocks) = 'array' AND jsonb_array_length(blocks) <= 200 AND octet_length(blocks::text) <= 524288)");

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER landing_templates_organization_id_immutable
            BEFORE UPDATE OF organization_id ON landing_templates
            FOR EACH ROW EXECUTE FUNCTION prevent_organization_id_change()
            SQL);
        RowLevelSecurity::enable('landing_templates');
    }

    public function down(): void
    {
        RowLevelSecurity::disable('landing_templates');
        Schema::dropIfExists('landing_templates');
    }
};
