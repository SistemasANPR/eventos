<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use DomainException;

/** La rúbrica vigente del tipo de la propuesta está en pausa: no se puede calificar por ahora (plan 042). */
final class RubricPaused extends DomainException
{
    public const CODE = 'RUBRIC_PAUSED';

    public function __construct()
    {
        parent::__construct(__('reviewer.rubric_paused').' ('.self::CODE.')');
    }
}
