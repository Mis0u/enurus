<?php

declare(strict_types=1);

namespace App\Service\ProfileSharing\WorkoutCopy;

use App\Entity\Exercise;
use App\Entity\ExerciseMuscle;
use App\Enum\Entity\ExerciceMuscle\MuscleTypeEnum;
use App\Service\Exercise\ExerciseNameTranslator;

/**
 * Données prêtes à afficher des deux fenêtres du bouton « Copier cette séance » : récapitulatif
 * des exercices ajoutés à la bibliothèque, et liste des exercices qui exigent un poids de corps.
 *
 * @phpstan-type CopiedExercisePreview array{name: string, primaryMuscles: list<string>, secondaryMuscles: list<string>}
 * @phpstan-type WorkoutCopyPreview array{created: list<CopiedExercisePreview>, restored: list<CopiedExercisePreview>, bodyweightExerciseNames: list<string>}
 */
final readonly class WorkoutCopyPreviewBuilder
{
    public function __construct(
        private ExerciseNameTranslator $exerciseNameTranslator,
    ) {
    }

    /**
     * @return WorkoutCopyPreview
     */
    public function build(WorkoutCopyPlan $plan): array
    {
        return [
            'created' => array_map($this->describe(...), $plan->exercisesToCreate()),
            'restored' => array_map($this->describe(...), $plan->exercisesToRestore()),
            'bodyweightExerciseNames' => array_map(
                fn (Exercise $exercise): string => $this->exerciseNameTranslator->translate($exercise),
                $plan->exercisesRequiringBodyweight(),
            ),
        ];
    }

    /**
     * Seuls des exercices personnalisés sont créés ou désarchivés : leur nom s'affiche tel quel.
     *
     * @return CopiedExercisePreview
     */
    private function describe(Exercise $exercise): array
    {
        return [
            'name' => $exercise->name,
            'primaryMuscles' => $this->muscleNames($exercise, MuscleTypeEnum::PRIMARY),
            'secondaryMuscles' => $this->muscleNames($exercise, MuscleTypeEnum::SECONDARY),
        ];
    }

    /**
     * @return list<string> clés de traduction (domaine `muscle`), de la tête aux pieds
     */
    private function muscleNames(Exercise $exercise, MuscleTypeEnum $type): array
    {
        $muscles = $exercise->exerciseMuscles->filter(static fn (ExerciseMuscle $muscle): bool => $muscle->type === $type)->toArray();
        usort($muscles, static fn (ExerciseMuscle $first, ExerciseMuscle $second): int => $first->muscleGroup->position <=> $second->muscleGroup->position);

        return array_map(static fn (ExerciseMuscle $muscle): string => $muscle->muscleGroup->name, $muscles);
    }
}
