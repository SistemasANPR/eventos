<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Plan 039: un aviso de privacidad publicado se puede ELIMINAR (no modificar). El disparador sigue impidiendo
 * cualquier UPDATE de una versión publicada; el DELETE se permite porque la regla de quién puede borrar qué vive en
 * la Action `DeletePrivacyNotice` y la base conserva la protección fuerte: la clave foránea de
 * `submissions.privacy_notice_version_id` (restrictOnDelete) impide borrar una versión que una propuesta aceptó.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_published_privacy_notice_change() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;

                IF OLD.published_at IS NOT NULL THEN
                    RAISE EXCEPTION 'El aviso de privacidad publicado no se puede modificar (versión %)', OLD.version
                        USING ERRCODE = 'integrity_constraint_violation';
                END IF;

                RETURN NEW;
            END;
            $$
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_published_privacy_notice_change() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.published_at IS NOT NULL THEN
                    RAISE EXCEPTION 'El aviso de privacidad publicado no se puede modificar ni borrar (versión %)', OLD.version
                        USING ERRCODE = 'integrity_constraint_violation';
                END IF;

                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;

                RETURN NEW;
            END;
            $$
            SQL);
    }
};
