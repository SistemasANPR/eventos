<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Plan 038, F1 (DA-10): sube los topes de la landing de 30 bloques y 128 KB a 200 bloques y 512 KB. El tope real lo aplica el
 * servidor (`LandingBlockRules::MAX_BLOCKS` y `MAX_DRAFT_BYTES`); la base conserva su cinturón de seguridad con los nuevos valores.
 * Es reversible: `down()` restaura el tope anterior (falla si ya hay una landing mayor, a propósito: no se pierde contenido).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->replace(200, 524_288);
    }

    public function down(): void
    {
        $this->replace(30, 131_072);
    }

    private function replace(int $blocks, int $bytes): void
    {
        DB::statement('ALTER TABLE event_landings DROP CONSTRAINT event_landings_draft_blocks_check');
        DB::statement('ALTER TABLE event_landings DROP CONSTRAINT event_landings_published_blocks_check');
        DB::statement("ALTER TABLE event_landings ADD CONSTRAINT event_landings_draft_blocks_check CHECK (jsonb_typeof(draft_blocks) = 'array' AND jsonb_array_length(draft_blocks) <= {$blocks} AND octet_length(draft_blocks::text) <= {$bytes})");
        DB::statement("ALTER TABLE event_landings ADD CONSTRAINT event_landings_published_blocks_check CHECK (published_blocks IS NULL OR (jsonb_typeof(published_blocks) = 'array' AND jsonb_array_length(published_blocks) <= {$blocks} AND octet_length(published_blocks::text) <= {$bytes}))");
    }
};
