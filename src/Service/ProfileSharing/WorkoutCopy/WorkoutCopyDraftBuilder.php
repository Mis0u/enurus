<?php

declare(strict_types=1);

namespace App\Service\ProfileSharing\WorkoutCopy;

use App\Entity\ExerciseSet;
use App\Entity\WorkoutExercise;
use App\Service\Utils\WeightConverterService;
use App\Service\Workout\Draft\WorkoutDraftExercise;

/**
 * Brouillon de séance (format de `workout--draft`) reprenant à l'identique les exercices et les
 * séries de la séance copiée, dans l'unité de celui qui copie. Jamais marqué « Repris de ta
 * séance du… » : ces séries ne viennent pas de son historique.
 *
 * @phpstan-import-type DraftSet from WorkoutDraftExercise
 */
final readonly class WorkoutCopyDraftBuilder
{
    public function __construct(
        private WeightConverterService $weightConverter,
    ) {
    }

    /**
     * À appeler une fois les exercices du plan enregistrés : le brouillon désigne leurs identifiants.
     *
     * @return list<WorkoutDraftExercise>
     */
    public function build(WorkoutCopyPlan $plan): array
    {
        return array_map(
            fn (WorkoutExercise $workoutExercise): WorkoutDraftExercise => new WorkoutDraftExercise(
                $this->targetExerciseId($plan, $workoutExercise),
                $this->draftSets($plan, $workoutExercise),
            ),
            $this->sortedByPosition($plan->source->workoutExercises->toArray()),
        );
    }

    private function targetExerciseId(WorkoutCopyPlan $plan, WorkoutExercise $workoutExercise): string
    {
        $targetId = $plan->decisionFor($workoutExercise->exercise)->target->id
            ?? throw new \LogicException('The exercises of a copy must be saved before building its draft.');

        return (string) $targetId;
    }

    /**
     * @return list<DraftSet>
     */
    private function draftSets(WorkoutCopyPlan $plan, WorkoutExercise $workoutExercise): array
    {
        return array_map(
            fn (ExerciseSet $set): array => [
                'weight' => $this->weightConverter->convertToLbs($set->weight, $plan->viewer->unitOfMeasure),
                'reps' => $set->reps,
                'duration' => $set->duration,
                'distance' => $set->distance,
            ],
            $this->sortedByPosition($workoutExercise->exerciseSets->toArray()),
        );
    }

    /**
     * @template T of WorkoutExercise|ExerciseSet
     *
     * @param array<T> $items
     * @return list<T>
     */
    private function sortedByPosition(array $items): array
    {
        usort($items, static fn (WorkoutExercise|ExerciseSet $first, WorkoutExercise|ExerciseSet $second): int => $first->position <=> $second->position);

        return $items;
    }
}
