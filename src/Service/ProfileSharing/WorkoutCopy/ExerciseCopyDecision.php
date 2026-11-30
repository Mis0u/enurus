<?php

declare(strict_types=1);

namespace App\Service\ProfileSharing\WorkoutCopy;

use App\Entity\Exercise;
use App\Enum\ProfileSharing\ExerciseCopyActionEnum;

/**
 * Exercice de la bibliothèque de celui qui copie (`target`) qui remplacera un exercice de la séance
 * copiée (`source`), et ce qu'il faut en faire avant.
 */
final readonly class ExerciseCopyDecision
{
    private function __construct(
        public Exercise $source,
        public Exercise $target,
        public ExerciseCopyActionEnum $action,
    ) {
    }

    public static function forExisting(Exercise $source, Exercise $existing): self
    {
        return new self($source, $existing, $existing->archived ? ExerciseCopyActionEnum::RESTORE : ExerciseCopyActionEnum::REUSE);
    }

    public static function forCreation(Exercise $source, Exercise $clone): self
    {
        return new self($source, $clone, ExerciseCopyActionEnum::CREATE);
    }
}
