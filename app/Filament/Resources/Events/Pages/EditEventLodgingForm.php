<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Models\ExtraFieldDefinition;

/** Editor del formulario de hospedajes (plan 030, DA-8): ver `EditEventFormFields`. */
class EditEventLodgingForm extends EditEventFormFields
{
    protected function scope(): string
    {
        return ExtraFieldDefinition::SCOPE_LODGING;
    }

    protected function listRoute(): string
    {
        return 'lodgings';
    }
}
