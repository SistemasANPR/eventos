<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Estado de una versión de rúbrica (plan 011, H-011-1; plan 042): se edita en borrador, se usa publicada y
 * una publicada se puede pausar (no se califica) y reanudar sin perder nada.
 */
enum RubricStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Paused = 'paused';
}
