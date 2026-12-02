<?php

declare(strict_types=1);

namespace App\Service\WorkoutPartnership;

use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Repository\WorkoutPartnershipRepository;

/**
 * Seul le demandeur peut encore changer de partenaire, et seulement tant qu'on ne lui a pas
 * répondu. La date est verrouillée tant qu'une demande est en attente ou confirmée : les deux
 * séances doivent rester du même jour.
 */
final readonly class WorkoutPartnershipEditStateResolver
{
    private const array DATE_LOCKING_STATUSES = [
        WorkoutPartnershipStatusEnum::PENDING,
        WorkoutPartnershipStatusEnum::CONFIRMED,
    ];

    public function __construct(
        private WorkoutPartnershipRepository $partnershipRepository,
    ) {
    }

    public function resolve(Workout $workout): WorkoutPartnershipEditState
    {
        $partnership = $this->partnershipRepository->findInvolvingWorkout($workout);

        if (null === $partnership) {
            return new WorkoutPartnershipEditState(partnerEditable: true, dateLocked: false);
        }

        $partnerEditable = $this->isEditableBy($partnership, $workout);

        return new WorkoutPartnershipEditState(
            partnerEditable: $partnerEditable,
            dateLocked: \in_array($partnership->status, self::DATE_LOCKING_STATUSES, true),
            currentPartner: $partnerEditable ? $partnership->partner : null,
            status: $partnership->status,
            counterpartAlias: $partnership->counterpartAliasOf($workout),
        );
    }

    private function isEditableBy(WorkoutPartnership $partnership, Workout $workout): bool
    {
        return WorkoutPartnershipStatusEnum::PENDING === $partnership->status
            && $partnership->requesterWorkout === $workout;
    }
}
