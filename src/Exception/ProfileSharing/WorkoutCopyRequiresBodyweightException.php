<?php

declare(strict_types=1);

namespace App\Exception\ProfileSharing;

use App\Entity\Exercise;

final class WorkoutCopyRequiresBodyweightException extends \RuntimeException
{
    /**
     * @param list<Exercise> $exercises exercices au poids de corps de la copie, tels qu'ils seraient dans la bibliothèque de celui qui copie
     */
    public function __construct(
        public readonly array $exercises,
    ) {
        parent::__construct('A bodyweight is required to copy this workout.');
    }
}
