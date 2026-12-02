<?php

declare(strict_types=1);

namespace App\Service\WorkoutPartnership;

use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Exception\WorkoutPartnership\WorkoutPartnershipException;
use App\Exception\WorkoutPartnership\WorkoutPartnershipFailureReasonEnum;
use App\Repository\WorkoutPartnershipRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Ne porte que les transitions d'état. Savoir QUI a le droit de répondre (le partenaire),
 * d'annuler (le demandeur) ou de retirer la mention (l'un des deux) relève du Voter.
 */
final readonly class WorkoutPartnershipResponseService
{
    private const string CALENDAR_DAY_FORMAT = 'Y-m-d';

    public function __construct(
        private WorkoutPartnershipRepository $partnershipRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Le partenaire relie l'une de ses séances : même jour calendaire que celle du demandeur
     * (heure murale, sans fuseau, comme `performedAt`), et libre de toute autre ligne.
     */
    public function link(WorkoutPartnership $partnership, Workout $partnerWorkout): void
    {
        $this->assertStatus($partnership, WorkoutPartnershipStatusEnum::PENDING);
        $this->assertLinkable($partnership, $partnerWorkout);

        $partnership->partnerWorkout = $partnerWorkout;
        $partnership->refreshAliases();
        $this->transition($partnership, WorkoutPartnershipStatusEnum::CONFIRMED);

        $this->entityManager->flush();
    }

    public function decline(WorkoutPartnership $partnership): void
    {
        $this->assertStatus($partnership, WorkoutPartnershipStatusEnum::PENDING);
        $this->transition($partnership, WorkoutPartnershipStatusEnum::DECLINED);

        $this->entityManager->flush();
    }

    public function withdraw(WorkoutPartnership $partnership): void
    {
        $this->assertStatus($partnership, WorkoutPartnershipStatusEnum::CONFIRMED);
        $this->transition($partnership, WorkoutPartnershipStatusEnum::WITHDRAWN);

        $this->entityManager->flush();
    }

    /**
     * Retrait par le demandeur d'une demande encore sans réponse : rien à conserver, la ligne est
     * supprimée et la séance redevient libre.
     */
    public function cancel(WorkoutPartnership $partnership): void
    {
        $this->assertStatus($partnership, WorkoutPartnershipStatusEnum::PENDING);

        $this->entityManager->remove($partnership);
        $this->entityManager->flush();
    }

    private function assertLinkable(WorkoutPartnership $partnership, Workout $partnerWorkout): void
    {
        if ($partnership->partner !== $partnerWorkout->owner) {
            throw new WorkoutPartnershipException(WorkoutPartnershipFailureReasonEnum::NOT_PARTNER_WORKOUT);
        }

        if (! $this->isSameDay($partnership, $partnerWorkout)) {
            throw new WorkoutPartnershipException(WorkoutPartnershipFailureReasonEnum::DIFFERENT_DAY);
        }

        if (null !== $this->partnershipRepository->findInvolvingWorkout($partnerWorkout)) {
            throw new WorkoutPartnershipException(WorkoutPartnershipFailureReasonEnum::WORKOUT_ALREADY_LINKED);
        }
    }

    private function isSameDay(WorkoutPartnership $partnership, Workout $partnerWorkout): bool
    {
        $requesterWorkout = $partnership->requesterWorkout
            ?? throw new \LogicException('A pending partnership always has its requester workout.');

        return $requesterWorkout->performedAt->format(self::CALENDAR_DAY_FORMAT)
            === $partnerWorkout->performedAt->format(self::CALENDAR_DAY_FORMAT);
    }

    private function transition(WorkoutPartnership $partnership, WorkoutPartnershipStatusEnum $target): void
    {
        $partnership->status = $target;
        $partnership->respondedAt = $this->clock->now();
    }

    private function assertStatus(WorkoutPartnership $partnership, WorkoutPartnershipStatusEnum $expected): void
    {
        if ($expected !== $partnership->status) {
            throw new WorkoutPartnershipException(WorkoutPartnershipFailureReasonEnum::INVALID_TRANSITION);
        }
    }
}
