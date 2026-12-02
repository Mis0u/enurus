<?php

declare(strict_types=1);

namespace App\Service\WorkoutPartnership;

use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Service\ProfileSharing\WorkoutCopy\WorkoutCopyPreviewBuilder;

/**
 * Une demande de séance à deux reçue, prête à afficher : la séance du demandeur et ses compteurs,
 * les séances du même jour que le partenaire peut y relier, et l'aperçu de sa reprise.
 *
 * @phpstan-import-type WorkoutCopyPreview from WorkoutCopyPreviewBuilder
 */
final readonly class WorkoutPartnershipInboxEntry
{
    /**
     * @param list<Workout>      $linkableWorkouts
     * @param WorkoutCopyPreview $copyPreview
     */
    public function __construct(
        public WorkoutPartnership $partnership,
        public User $requester,
        public Workout $requesterWorkout,
        public int $exerciseCount,
        public int $setCount,
        public array $linkableWorkouts,
        public array $copyPreview,
    ) {
    }
}
