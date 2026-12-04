<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Models\ExtraFieldDefinition;

/** Editor del formulario de patrocinadores (plan 030, DA-8): ver `EditEventFormFields`. */
class EditEventSponsorForm extends EditEventFormFields
{
    protected function scope(): string
    {
        return ExtraFieldDefinition::SCOPE_SPONSOR;
    }

    protected function listRoute(): string
    {
        return 'sponsors';
    }
}
