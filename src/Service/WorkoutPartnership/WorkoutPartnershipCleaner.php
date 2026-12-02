<?php

declare(strict_types=1);

namespace App\Service\WorkoutPartnership;

use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Repository\WorkoutPartnershipRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ce que deviennent les séances à deux quand une séance, un compte ou une connexion disparaît.
 * Une demande en attente n'a plus d'objet : elle est supprimée. Une mention confirmée reste
 * figée chez l'autre, jusqu'à ce qu'il ne reste plus aucune séance à laquelle l'afficher.
 *
 * Ne flushe jamais : s'insère dans la transaction de l'appelant. Non `final` : doublé par
 * `ProfileConnectionResponseServiceTest` et `AccountDeletionServiceTest`.
 */
readonly class WorkoutPartnershipCleaner
{
    public function __construct(
        private WorkoutPartnershipRepository $partnershipRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function detachWorkout(Workout $workout): void
    {
        $partnership = $this->partnershipRepository->findInvolvingWorkout($workout);

        if (null === $partnership) {
            return;
        }

        $partnership->detachWorkout($workout);
        $this->removeIfObsolete($partnership);
    }

    public function detachUser(User $user): void
    {
        foreach ($this->partnershipRepository->findInvolvingUser($user) as $partnership) {
            $partnership->detachUser($user);
            $this->removeIfObsolete($partnership);
        }
    }

    public function cancelPendingBetween(User $first, User $second): void
    {
        foreach ($this->partnershipRepository->findPendingBetween($first, $second) as $partnership) {
            $this->entityManager->remove($partnership);
        }
    }

    private function removeIfObsolete(WorkoutPartnership $partnership): void
    {
        if (WorkoutPartnershipStatusEnum::PENDING === $partnership->status || $partnership->hasNoWorkoutLeft()) {
            $this->entityManager->remove($partnership);
        }
    }
}
