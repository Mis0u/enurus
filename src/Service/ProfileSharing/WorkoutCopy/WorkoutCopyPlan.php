<?php

declare(strict_types=1);

namespace App\Service\ProfileSharing\WorkoutCopy;

use App\Entity\Exercise;
use App\Entity\User;
use App\Entity\Workout;
use App\Enum\ProfileSharing\ExerciseCopyActionEnum;

/**
 * Ce que la copie d'une séance changera dans la bibliothèque de celui qui copie, calculé sans rien
 * écrire : il sert à la fois au récapitulatif affiché avant la copie et à la copie elle-même.
 */
final readonly class WorkoutCopyPlan
{
    /**
     * @param list<ExerciseCopyDecision> $decisions une par exercice distinct de la séance
     */
    public function __construct(
        public Workout $source,
        public User $viewer,
        private array $decisions,
    ) {
    }

    public function decisionFor(Exercise $source): ExerciseCopyDecision
    {
        foreach ($this->decisions as $decision) {
            if ($decision->source === $source) {
                return $decision;
            }
        }

        throw new \LogicException('This exercise is not part of the copied workout.');
    }

    /**
     * @return list<Exercise>
     */
    public function exercisesToCreate(): array
    {
        return $this->targetsOf(ExerciseCopyActionEnum::CREATE);
    }

    /**
     * @return list<Exercise>
     */
    public function exercisesToRestore(): array
    {
        return $this->targetsOf(ExerciseCopyActionEnum::RESTORE);
    }

    public function requiresConfirmation(): bool
    {
        return [] !== $this->exercisesToCreate() || [] !== $this->exercisesToRestore();
    }

    /**
     * Jugé sur l'exercice de celui qui copie : c'est lui qui figurera dans sa séance.
     *
     * @return list<Exercise>
     */
    public function exercisesRequiringBodyweight(): array
    {
        if (null !== $this->viewer->bodyweightKg) {
            return [];
        }

        return $this->uniqueTargets(array_filter(
            $this->decisions,
            static fn (ExerciseCopyDecision $decision): bool => null !== $decision->target->bodyweightPercent,
        ));
    }

    public function isBlockedByMissingBodyweight(): bool
    {
        return [] !== $this->exercisesRequiringBodyweight();
    }

    /**
     * @return list<Exercise>
     */
    private function targetsOf(ExerciseCopyActionEnum $action): array
    {
        return $this->uniqueTargets(array_filter(
            $this->decisions,
            static fn (ExerciseCopyDecision $decision): bool => $decision->action === $action,
        ));
    }

    /**
     * @param array<ExerciseCopyDecision> $decisions
     * @return list<Exercise>
     */
    private function uniqueTargets(array $decisions): array
    {
        $targets = [];
        foreach ($decisions as $decision) {
            $targets[spl_object_id($decision->target)] = $decision->target;
        }

        return array_values($targets);
    }
}
