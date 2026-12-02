<?php

declare(strict_types=1);

namespace App\Controller\WorkoutPartnership;

use App\Controller\Trait\ValidatesFormCsrfTokenTrait;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Exception\WorkoutPartnership\WorkoutPartnershipException;
use App\Security\Voter\WorkoutPartnershipVoter;
use App\Service\Badge\BadgeSyncService;
use App\Service\WorkoutPartnership\WorkoutPartnershipFailureMessageResolver;
use App\Service\WorkoutPartnership\WorkoutPartnershipResponseService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Retirer la mention d'une séance à deux confirmée, depuis sa propre séance : elle disparaît des
 * deux côtés. Retour sur la séance de celui qui retire.
 */
#[Route(path: [
    'fr' => '/connexions/seances-a-deux/{id}/retirer',
    'en' => '/connections/workouts-together/{id}/withdraw',
    'it' => '/connessioni/allenamenti-in-coppia/{id}/rimuovi',
    'es' => '/conexiones/entrenamientos-en-pareja/{id}/retirar',
    'pt' => '/conexoes/treinos-a-dois/{id}/retirar',
    'de' => '/verbindungen/gemeinsame-trainings/{id}/entfernen',
    'nl' => '/verbindingen/samen-trainen/{id}/verwijderen',
    'pl' => '/polaczenia/wspolne-treningi/{id}/usun',
], name: 'app_workout_partnership_withdraw', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
final class WorkoutPartnershipWithdrawController extends AbstractController
{
    use ValidatesFormCsrfTokenTrait;

    public const string CSRF_TOKEN_PREFIX = 'workout_partnership_withdraw_';

    public function __construct(
        private readonly WorkoutPartnershipResponseService $responseService,
        private readonly WorkoutPartnershipFailureMessageResolver $messageResolver,
        private readonly TranslatorInterface $translator,
        private readonly BadgeSyncService $badgeSyncService,
    ) {
    }

    #[IsGranted(WorkoutPartnershipVoter::WITHDRAW, subject: 'partnership')]
    public function __invoke(Request $request, WorkoutPartnership $partnership): Response
    {
        $this->denyUnlessValidFormCsrfToken($request, self::CSRF_TOKEN_PREFIX . $partnership->id);
        $user = $this->authenticatedUser();
        $ownWorkout = $this->ownWorkoutIn($partnership, $user);

        try {
            $this->responseService->withdraw($partnership);
            // Retrait silencieux : un badge Duo redevenu immérité disparaît sans popup. Celui de
            // l'autre partie suit à son prochain passage sur le tableau de bord.
            $this->badgeSyncService->sync($user);
            $this->addFlash('success', $this->translator->trans('workout_partnership.flash.withdrawn', [], 'navigation'));
        } catch (WorkoutPartnershipException $exception) {
            $this->addFlash('error', $this->messageResolver->forFailure($exception));
        }

        return null === $ownWorkout
            ? $this->redirectToRoute('app_workout_list')
            : $this->redirectToRoute('app_workout_show', [
                'id' => $ownWorkout->id,
            ]);
    }

    private function ownWorkoutIn(WorkoutPartnership $partnership, User $user): ?Workout
    {
        return $partnership->requester === $user ? $partnership->requesterWorkout : $partnership->partnerWorkout;
    }

    private function authenticatedUser(): User
    {
        $user = $this->getUser();

        if (! $user instanceof User) {
            throw new \LogicException('User must be authenticated.');
        }

        return $user;
    }
}
