<?php

declare(strict_types=1);

namespace App\Controller\Trait;

use App\Entity\ProfileConnection;
use App\Entity\User;
use App\Entity\Workout;

/**
 * Séance demandée via une connexion : elle doit appartenir à l'autre partie de cette connexion,
 * sinon elle n'existe pas pour celui qui la regarde (404, jamais 403 qui confirmerait son existence).
 */
trait ResolvesConnectionWorkoutTrait
{
    private function authenticatedViewer(): User
    {
        $viewer = $this->getUser();

        if (! $viewer instanceof User) {
            throw new \LogicException('User must be authenticated.');
        }

        return $viewer;
    }

    /**
     * @return User le sujet de la connexion, propriétaire de la séance
     */
    private function denyUnlessWorkoutOfCounterpart(ProfileConnection $connection, User $viewer, Workout $workout): User
    {
        $subject = $connection->counterpartOf($viewer);

        if ($workout->owner !== $subject) {
            throw $this->createNotFoundException();
        }

        return $subject;
    }
}
