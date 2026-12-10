<?php

declare(strict_types=1);

use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de versiones de una landing (plan 038, F5, DA-13): una foto de los bloques al publicar, al guardar el borrador a mano y
 * antes de restaurar otra versión. Ámbito: **evento** (la landing de un evento o de una convocatoria). Se conservan las últimas 30
 * por landing (`RecordLandingVersion`). Las claves foráneas compuestas garantizan que la versión, su landing y su evento son de la
 * misma organización.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained()->restrictOnDelete();
            $table->uuid('event_id');
            $table->uuid('event_landing_id');
            $table->unsignedInteger('landing_version');
            $table->string('kind', 12);
            $table->jsonb('blocks');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at', 6)->nullable();

            $table->foreign(['event_id', 'organization_id'])
                ->references(['id', 'organization_id'])->on('events')->restrictOnDelete();
            $table->foreign(['event_landing_id', 'event_id', 'organization_id'])
                ->references(['id', 'event_id', 'organization_id'])->on('event_landings')->cascadeOnDelete();

            $table->index(['event_landing_id', 'created_at']);
        });

        DB::statement("ALTER TABLE landing_versions ADD CONSTRAINT landing_versions_kind_check CHECK (kind IN ('published', 'draft', 'restore'))");
        DB::statement("ALTER TABLE landing_versions ADD CONSTRAINT landing_versions_blocks_check CHECK (jsonb_typeof(blocks) = 'array' AND jsonb_array_length(blocks) <= 200 AND octet_length(blocks::text) <= 524288)");

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER landing_versions_organization_id_immutable
            BEFORE UPDATE OF organization_id ON landing_versions
            FOR EACH ROW EXECUTE FUNCTION prevent_organization_id_change()
            SQL);
        RowLevelSecurity::enable('landing_versions');
    }

    public function down(): void
    {
        RowLevelSecurity::disable('landing_versions');
        Schema::dropIfExists('landing_versions');
    }
};
