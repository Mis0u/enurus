<?php

declare(strict_types=1);

namespace App\Service\ProfileSharing\WorkoutCopy;

use App\Entity\Exercise;
use App\Entity\User;
use App\Entity\Workout;
use App\Repository\ExerciseRepository;
use App\Service\Exercise\ExerciseNameNormalizer;

/**
 * Décide, pour chaque exercice d'une séance d'une connexion, quel exercice de sa propre
 * bibliothèque celui qui copie utilisera :
 * - exercice public : repris tel quel ;
 * - exercice personnalisé : le sien de même nom et de même type de mesure (désarchivé au besoin),
 *   sinon une copie sous le même nom, ou sous un nom suffixé si ce nom est déjà pris par un
 *   exercice d'un autre type de mesure.
 */
final readonly class WorkoutCopyPlanner
{
    public function __construct(
        private ExerciseRepository $exerciseRepository,
        private ExerciseNameNormalizer $normalizer,
        private CopiedExerciseNameFormatter $nameFormatter,
        private ExerciseCloner $cloner,
    ) {
    }

    public function plan(Workout $source, User $viewer): WorkoutCopyPlan
    {
        $sourceExercises = $this->distinctExercises($source);
        $customExercises = array_values(array_filter(
            $sourceExercises,
            fn (Exercise $exercise): bool => $this->belongsToSomeoneElse($exercise, $viewer),
        ));
        $index = $this->viewerExerciseIndex($customExercises, $viewer);

        return new WorkoutCopyPlan($source, $viewer, array_map(
            fn (Exercise $exercise): ExerciseCopyDecision => \in_array($exercise, $customExercises, true)
                ? $this->decideForCustom($exercise, $viewer, $index)
                : ExerciseCopyDecision::forExisting($exercise, $exercise),
            $sourceExercises,
        ));
    }

    /**
     * @return list<Exercise>
     */
    private function distinctExercises(Workout $source): array
    {
        $exercises = [];
        foreach ($source->workoutExercises as $workoutExercise) {
            $exercises[spl_object_id($workoutExercise->exercise)] = $workoutExercise->exercise;
        }

        return array_values($exercises);
    }

    private function belongsToSomeoneElse(Exercise $exercise, User $viewer): bool
    {
        return ! $exercise->isPublic && $exercise->owner !== $viewer;
    }

    /**
     * @param list<Exercise> $customExercises
     */
    private function viewerExerciseIndex(array $customExercises, User $viewer): CopyTargetExerciseIndex
    {
        $candidateNames = [];
        foreach ($customExercises as $exercise) {
            $candidateNames[] = $this->normalizer->normalize($exercise->name);
            $candidateNames[] = $this->normalizer->normalize($this->nameFormatter->format($exercise, $viewer));
        }

        return new CopyTargetExerciseIndex(
            $this->normalizer,
            $this->exerciseRepository->findCustomByOwnerAndNormalizedNames($viewer, array_values(array_unique($candidateNames))),
        );
    }

    private function decideForCustom(Exercise $source, User $viewer, CopyTargetExerciseIndex $index): ExerciseCopyDecision
    {
        $name = $this->targetName($source, $viewer, $index);
        $existing = $index->findMatching($name, $source->measurementType);

        if (null !== $existing) {
            return ExerciseCopyDecision::forExisting($source, $existing);
        }

        $clone = $this->cloner->cloneFor($source, $viewer, $name);
        $index->add($clone);

        return ExerciseCopyDecision::forCreation($source, $clone);
    }

    private function targetName(Exercise $source, User $viewer, CopyTargetExerciseIndex $index): string
    {
        $isNameFree = ! $index->hasName($source->name);
        $isNameUsedForTheSameMeasurement = null !== $index->findMatching($source->name, $source->measurementType);

        return $isNameFree || $isNameUsedForTheSameMeasurement
            ? $source->name
            : $this->nameFormatter->format($source, $viewer);
    }
}
