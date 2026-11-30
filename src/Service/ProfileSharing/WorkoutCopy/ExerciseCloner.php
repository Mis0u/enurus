<?php

declare(strict_types=1);

namespace App\Service\ProfileSharing\WorkoutCopy;

use App\Entity\Exercise;
use App\Entity\ExerciseMuscle;
use App\Entity\User;

/**
 * Copie indépendante d'un exercice personnalisé dans la bibliothèque d'un autre utilisateur : plus
 * aucun lien avec l'original, que son propriétaire peut ensuite modifier ou supprimer librement.
 * Rien n'est persisté ici.
 */
final readonly class ExerciseCloner
{
    public function cloneFor(Exercise $source, User $owner, string $name): Exercise
    {
        $clone = new Exercise();
        $clone->name = $name;
        $clone->description = $source->description;
        $clone->measurementType = $source->measurementType;
        $clone->bodyweightPercent = $source->bodyweightPercent;
        $clone->owner = $owner;

        foreach ($source->exerciseMuscles as $sourceMuscle) {
            $clone->exerciseMuscles->add($this->cloneMuscle($sourceMuscle, $clone));
        }

        return $clone;
    }

    private function cloneMuscle(ExerciseMuscle $sourceMuscle, Exercise $clone): ExerciseMuscle
    {
        $muscle = new ExerciseMuscle();
        $muscle->exercise = $clone;
        $muscle->muscleGroup = $sourceMuscle->muscleGroup;
        $muscle->type = $sourceMuscle->type;

        return $muscle;
    }
}
