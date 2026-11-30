<?php

declare(strict_types=1);

namespace App\Enum\ProfileSharing;

/**
 * Ce que la copie d'une séance d'une connexion fait d'un de ses exercices dans la bibliothèque de
 * celui qui copie.
 */
enum ExerciseCopyActionEnum: string
{
    case REUSE = 'reuse';
    case RESTORE = 'restore';
    case CREATE = 'create';
}
