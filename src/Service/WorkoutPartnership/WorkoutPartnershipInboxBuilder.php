<?php

declare(strict_types=1);

namespace App\Service\WorkoutPartnership;

use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use App\Entity\WorkoutPartnership;
use App\Repository\WorkoutPartnershipRepository;
use App\Service\ProfileSharing\WorkoutCopy\WorkoutCopyPlanner;
use App\Service\ProfileSharing\WorkoutCopy\WorkoutCopyPreviewBuilder;

/**
 * Les « Séances à confirmer » de la page Connexions. Quelques requêtes par demande (séances du
 * jour, aperçu de reprise) : il n'y en a jamais qu'une poignée en attente.
 */
final readonly class WorkoutPartnershipInboxBuilder
{
    public function __construct(
        private WorkoutPartnershipRepository $partnershipRepository,
        private WorkoutCopyPlanner $copyPlanner,
        private WorkoutCopyPreviewBuilder $copyPreviewBuilder,
    ) {
    }

    /**
     * @return list<WorkoutPartnershipInboxEntry>
     */
    public function build(User $partner): array
    {
        return array_map(
            fn (WorkoutPartnership $partnership): WorkoutPartnershipInboxEntry => $this->buildEntry($partnership, $partner),
            $this->partnershipRepository->findPendingForPartner($partner),
        );
    }

    private function buildEntry(WorkoutPartnership $partnership, User $partner): WorkoutPartnershipInboxEntry
    {
        $requesterWorkout = $partnership->requesterWorkout
            ?? throw new \LogicException('A pending partnership always has its requester workout.');

        return new WorkoutPartnershipInboxEntry(
            partnership: $partnership,
            requester: $requesterWorkout->owner,
            requesterWorkout: $requesterWorkout,
            exerciseCount: $requesterWorkout->workoutExercises->count(),
            setCount: $this->countSets($requesterWorkout),
            linkableWorkouts: $this->partnershipRepository->findUnlinkedWorkoutsOfDay($partner, $requesterWorkout->performedAt),
            copyPreview: $this->copyPreviewBuilder->build($this->copyPlanner->plan($requesterWorkout, $partner)),
        );
    }

    private function countSets(Workout $workout): int
    {
        return array_sum($workout->workoutExercises->map(
            static fn (WorkoutExercise $workoutExercise): int => $workoutExercise->exerciseSets->count(),
        )->toArray());
    }
}
