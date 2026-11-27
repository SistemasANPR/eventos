<?php

declare(strict_types=1);

namespace App\Support\Program\Agenda;

/** Un lugar del evento (sala o externo) para elegirlo en «Mover…» (plan 031, F5). `external` lo marca como lugar externo. */
final readonly class AgendaPlace
{
    public function __construct(
        public string $id,
        public string $name,
        public bool $external = false,
    ) {}
}
