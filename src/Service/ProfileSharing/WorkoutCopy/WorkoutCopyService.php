<?php

declare(strict_types=1);

namespace App\Service\ProfileSharing\WorkoutCopy;

use App\Entity\User;
use App\Entity\Workout;
use App\Exception\ProfileSharing\WorkoutCopyRequiresBodyweightException;
use App\Service\Workout\Draft\WorkoutDraftExercise;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Copie une séance d'une connexion : ajoute à la bibliothèque de celui qui copie les exercices qui
 * lui manquent (créés ou désarchivés), puis renvoie le brouillon qui pré-remplira sa propre
 * séance. Rien n'est enregistré comme séance : c'est lui qui la validera.
 */
final readonly class WorkoutCopyService
{
    public function __construct(
        private WorkoutCopyPlanner $planner,
        private WorkoutCopyDraftBuilder $draftBuilder,
        private EntityManagerInterface $em,
    ) {
    }

    /**
     * Le plan est recalculé ici, jamais repris du récapitulatif affiché : la bibliothèque a pu
     * changer entre-temps.
     *
     * @return list<WorkoutDraftExercise>
     *
     * @throws WorkoutCopyRequiresBodyweightException sans aucune écriture en base
     */
    public function copy(Workout $source, User $viewer): array
    {
        $plan = $this->planner->plan($source, $viewer);

        if ($plan->isBlockedByMissingBodyweight()) {
            throw new WorkoutCopyRequiresBodyweightException($plan->exercisesRequiringBodyweight());
        }

        $this->completeLibrary($plan);

        return $this->draftBuilder->build($plan);
    }

    private function completeLibrary(WorkoutCopyPlan $plan): void
    {
        foreach ($plan->exercisesToCreate() as $exercise) {
            $this->em->persist($exercise);
        }

        foreach ($plan->exercisesToRestore() as $exercise) {
            $exercise->archived = false;
        }

        $this->em->flush();
    }
}
