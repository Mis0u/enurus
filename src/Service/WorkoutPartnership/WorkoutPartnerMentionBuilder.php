<?php

declare(strict_types=1);

namespace App\Service\WorkoutPartnership;

use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Repository\ProfileConnectionRepository;
use App\Repository\WorkoutPartnershipRepository;
use App\Security\Voter\ProfileConnectionVoter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Mentions « Séance faite avec… » des séances affichées, vues par l'utilisateur connecté. Seule
 * une séance à deux confirmée en donne une. Le lien vers le tableau de bord du partenaire suit
 * exactement `ProfileConnectionVoter::VIEW` : jamais de lien qui mènerait à un refus.
 */
final readonly class WorkoutPartnerMentionBuilder
{
    public function __construct(
        private WorkoutPartnershipRepository $partnershipRepository,
        private ProfileConnectionRepository $connectionRepository,
        private AuthorizationCheckerInterface $authorizationChecker,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function forWorkout(Workout $workout, User $viewer): ?WorkoutPartnerMention
    {
        return $this->forWorkouts([$workout], $viewer)[(string) $workout->id] ?? null;
    }

    /**
     * @param list<Workout> $workouts
     *
     * @return array<string, WorkoutPartnerMention> indexé par identifiant de séance
     */
    public function forWorkouts(array $workouts, User $viewer): array
    {
        $mentions = [];

        foreach ($this->partnershipRepository->findConfirmedInvolvingWorkouts($workouts) as $partnership) {
            foreach ($workouts as $workout) {
                if ($partnership->concernsWorkout($workout)) {
                    $mentions[(string) $workout->id] = $this->mentionFor($partnership, $workout, $viewer);
                }
            }
        }

        return $mentions;
    }

    private function mentionFor(WorkoutPartnership $partnership, Workout $workout, User $viewer): WorkoutPartnerMention
    {
        return new WorkoutPartnerMention(
            partnershipId: (string) $partnership->id,
            alias: $partnership->counterpartAliasOf($workout),
            dashboardUrl: $this->dashboardUrlOf($partnership->counterpartOf($workout), $viewer),
        );
    }

    private function dashboardUrlOf(?User $counterpart, User $viewer): ?string
    {
        if (null === $counterpart || $counterpart === $viewer) {
            return null;
        }

        $connection = $this->connectionRepository->findBetween($viewer, $counterpart);

        if (null === $connection || ! $this->authorizationChecker->isGranted(ProfileConnectionVoter::VIEW, $connection)) {
            return null;
        }

        return $this->urlGenerator->generate('app_profile_connection_dashboard', [
            'id' => $connection->id,
        ]);
    }
}
