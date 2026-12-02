<?php

declare(strict_types=1);

namespace App\Service\WorkoutPartnership;

use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\ProfileConnection\ProfileConnectionStatusEnum;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Exception\WorkoutPartnership\WorkoutPartnershipException;
use App\Exception\WorkoutPartnership\WorkoutPartnershipFailureReasonEnum;
use App\Repository\ProfileConnectionRepository;
use App\Repository\WorkoutPartnershipRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Désigner un partenaire sur sa séance. Seule une connexion acceptée peut l'être, et une séance
 * ne figure que dans une seule ligne : après un refus ou un retrait, plus de nouvelle demande pour
 * elle. Le propriétaire de la séance (le demandeur) est vérifié par le Voter de séance en amont.
 */
final readonly class WorkoutPartnershipRequestService
{
    public function __construct(
        private WorkoutPartnershipRepository $partnershipRepository,
        private ProfileConnectionRepository $connectionRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private WorkoutPartnershipRequestNotifier $requestNotifier,
    ) {
    }

    public function request(Workout $workout, User $partner): WorkoutPartnership
    {
        $this->assertCanBeRequested($workout, $partner);

        $partnership = new WorkoutPartnership($workout, $partner, $this->clock->now());
        $this->entityManager->persist($partnership);
        $this->entityManager->flush();

        $this->requestNotifier->notify($partnership);

        return $partnership;
    }

    /**
     * Le partenaire choisi dans le formulaire d'édition. Inchangé : rien ne se passe. Une demande
     * encore en attente est annulée puis remplacée ; une demande à laquelle on a répondu ne se
     * change plus (il faut retirer la mention).
     */
    public function replace(Workout $workout, ?User $partner): void
    {
        $existing = $this->partnershipRepository->findInvolvingWorkout($workout);

        if (null !== $existing && $existing->counterpartOf($workout) === $partner) {
            return;
        }

        if (null !== $existing) {
            $this->cancelPending($existing);
        }

        if (null !== $partner) {
            $this->request($workout, $partner);
        }
    }

    private function cancelPending(WorkoutPartnership $partnership): void
    {
        if (WorkoutPartnershipStatusEnum::PENDING !== $partnership->status) {
            throw new WorkoutPartnershipException(WorkoutPartnershipFailureReasonEnum::PARTNERSHIP_LOCKED);
        }

        $this->entityManager->remove($partnership);
        $this->entityManager->flush();
    }

    private function assertCanBeRequested(Workout $workout, User $partner): void
    {
        if ($workout->owner->id?->equals($partner->id)) {
            throw new WorkoutPartnershipException(WorkoutPartnershipFailureReasonEnum::SELF_REQUEST);
        }

        $connection = $this->connectionRepository->findBetween($workout->owner, $partner);

        if (ProfileConnectionStatusEnum::ACCEPTED !== $connection?->status) {
            throw new WorkoutPartnershipException(WorkoutPartnershipFailureReasonEnum::NOT_CONNECTED);
        }

        if (null !== $this->partnershipRepository->findInvolvingWorkout($workout)) {
            throw new WorkoutPartnershipException(WorkoutPartnershipFailureReasonEnum::WORKOUT_ALREADY_LINKED);
        }
    }
}
