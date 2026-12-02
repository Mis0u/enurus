<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Entity\User;
use App\Repository\ProfileConnectionRepository;
use App\Repository\WorkoutPartnershipRepository;
use Twig\Attribute\AsTwigFunction;

final readonly class ProfileConnectionPendingCountExtension
{
    public function __construct(
        private ProfileConnectionRepository $profileConnectionRepository,
        private WorkoutPartnershipRepository $workoutPartnershipRepository,
    ) {
    }

    /**
     * Ce qui attend une réponse sur la page Connexions : demandes de connexion et séances à deux.
     */
    #[AsTwigFunction('profile_connection_pending_count')]
    public function pendingCount(User $user): int
    {
        return $this->profileConnectionRepository->countPendingReceivedBy($user)
            + $this->workoutPartnershipRepository->countPendingForPartner($user);
    }
}
