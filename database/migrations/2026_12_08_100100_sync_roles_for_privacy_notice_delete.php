<?php

declare(strict_types=1);

use App\Actions\Organizations\SyncOrganizationRoles;
use App\Models\Organization;
use Illuminate\Database\Migrations\Migration;

/**
 * MIGRACIÓN DE DATOS: la matriz rol × permiso ganó `privacy_notices.delete` (plan 039), solo para `org_admin`. Las
 * organizaciones ya creadas necesitan volver a sembrar sus roles; la Action es idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Organization::query()->each(
            fn (Organization $organization) => app(SyncOrganizationRoles::class)->handle($organization),
        );
    }

    public function down(): void
    {
        // Sin reversa: quitar un permiso de la matriz es un cambio de la matriz, no de datos.
    }
};
