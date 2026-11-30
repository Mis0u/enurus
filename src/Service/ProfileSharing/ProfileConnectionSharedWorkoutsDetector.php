<?php

declare(strict_types=1);

namespace App\Service\ProfileSharing;

use App\Entity\ProfileConnection;
use App\Entity\User;
use App\Repository\WorkoutStatsRepository;
use App\Security\Voter\ProfileConnectionVoter;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Connexions dont `$viewer` peut ouvrir directement la liste des séances : l'autre partie les
 * partage et en a au moins une. Une connexion dont il ne peut pas voir les séances n'est jamais
 * interrogée : savoir qu'elle en a serait révéler son activité par un autre chemin.
 */
readonly class ProfileConnectionSharedWorkoutsDetector
{
    public function __construct(
        private WorkoutStatsRepository $workoutStatsRepository,
        private AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    /**
     * @param list<ProfileConnection> $connections
     * @return list<ProfileConnection>
     */
    public function findWithSharedWorkouts(User $viewer, array $connections): array
    {
        $viewable = array_values(array_filter(
            $connections,
            fn (ProfileConnection $connection): bool => $this->authorizationChecker->isGranted(ProfileConnectionVoter::VIEW_WORKOUTS, $connection),
        ));
        $ownerIdsWithWorkout = $this->workoutStatsRepository->findOwnerIdsWithAnyWorkout(array_map(
            static fn (ProfileConnection $connection): string => (string) $connection->counterpartOf($viewer)->id,
            $viewable,
        ));

        return array_values(array_filter(
            $viewable,
            static fn (ProfileConnection $connection): bool => \in_array((string) $connection->counterpartOf($viewer)->id, $ownerIdsWithWorkout, true),
        ));
    }
}
