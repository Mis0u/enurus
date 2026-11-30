<?php

declare(strict_types=1);

namespace App\Service\ProfileSharing\WorkoutCopy;

use App\Entity\Exercise;
use App\Entity\User;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Nom d'un exercice copié quand celui qui copie a déjà un exercice de ce nom pour un autre type de
 * mesure : « Gainage (Copie de user1234) ». Traduit dans sa langue une fois pour toutes, puis
 * enregistré tel quel comme n'importe quel nom saisi.
 */
final readonly class CopiedExerciseNameFormatter
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    public function format(Exercise $source, User $viewer): string
    {
        $nickname = $source->owner->nickname ?? throw new \LogicException('A copied exercise always has an owner.');
        $maxNameLength = Exercise::NAME_MAX_LENGTH - mb_strlen($this->translate('', $nickname, $viewer));

        return $this->translate(rtrim(mb_substr($source->name, 0, $maxNameLength)), $nickname, $viewer);
    }

    private function translate(string $name, string $nickname, User $viewer): string
    {
        return $this->translator->trans('profile_connection.workout.copy.exercise_name', [
            'name' => $name,
            'nickname' => $nickname,
        ], 'navigation', $viewer->locale);
    }
}
