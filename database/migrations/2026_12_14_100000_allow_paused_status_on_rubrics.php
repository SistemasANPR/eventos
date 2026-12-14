<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Estado `paused` de una versión de rúbrica (plan 042, DA-2; propuesta de datos aprobada el 2026-12-14). Solo
 * se amplía el `CHECK` de `rubrics.status`: no hay columnas nuevas y las filas actuales no cambian. Una versión
 * publicada se puede pausar y reanudar; la pausa impide calificar con ella sin tocar lo ya evaluado.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement('ALTER TABLE rubrics DROP CONSTRAINT rubrics_status_check');
            DB::statement("ALTER TABLE rubrics ADD CONSTRAINT rubrics_status_check CHECK (status IN ('draft', 'published', 'paused'))");
        });
    }

    /** Una versión pausada vuelve a publicada: el código anterior no conoce `paused`. */
    public function down(): void
    {
        DB::transaction(function (): void {
            DB::statement("UPDATE rubrics SET status = 'published' WHERE status = 'paused'");
            DB::statement('ALTER TABLE rubrics DROP CONSTRAINT rubrics_status_check');
            DB::statement("ALTER TABLE rubrics ADD CONSTRAINT rubrics_status_check CHECK (status IN ('draft', 'published'))");
        });
    }
};
