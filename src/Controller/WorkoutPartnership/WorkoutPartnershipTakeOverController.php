<?php

declare(strict_types=1);

namespace App\Controller\WorkoutPartnership;

use App\Controller\Trait\ValidatesDeleteRequestTrait;
use App\Entity\User;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Exception\ProfileSharing\WorkoutCopyRequiresBodyweightException;
use App\Security\Voter\WorkoutPartnershipVoter;
use App\Service\ProfileSharing\WorkoutCopy\WorkoutCopyService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * « Reprendre sa séance » : même copie que depuis les séances partagées d'une connexion
 * (`WorkoutCopyService`), mais sans exiger que le demandeur partage ses séances — l'avoir désigné
 * vaut accord pour celle-ci. Le brouillon renvoyé porte la date de la séance du demandeur et la
 * demande à confirmer, reliée à l'enregistrement (`WorkoutPartnerSubmissionHandler`).
 */
#[Route(path: [
    'fr' => '/connexions/seances-a-deux/{id}/reprendre',
    'en' => '/connections/workouts-together/{id}/take-over',
    'it' => '/connessioni/allenamenti-in-coppia/{id}/riprendi',
    'es' => '/conexiones/entrenamientos-en-pareja/{id}/retomar',
    'pt' => '/conexoes/treinos-a-dois/{id}/retomar',
    'de' => '/verbindungen/gemeinsame-trainings/{id}/uebernehmen',
    'nl' => '/verbindingen/samen-trainen/{id}/overnemen',
    'pl' => '/polaczenia/wspolne-treningi/{id}/przejmij',
], name: 'app_workout_partnership_take_over', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
final class WorkoutPartnershipTakeOverController extends AbstractController
{
    use ValidatesDeleteRequestTrait;

    public const string CSRF_TOKEN_PREFIX = 'workout_partnership_take_over_';

    private const string DRAFT_DATE_FORMAT = 'Y-m-d';

    public function __construct(
        private readonly WorkoutCopyService $workoutCopyService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[IsGranted(WorkoutPartnershipVoter::RESPOND, subject: 'partnership')]
    public function __invoke(Request $request, WorkoutPartnership $partnership): JsonResponse
    {
        if ($response = $this->denyUnlessXmlHttpRequest($request)) {
            return $response;
        }

        $this->denyUnlessValidCsrfToken($request, self::CSRF_TOKEN_PREFIX . $partnership->id);
        $requesterWorkout = $partnership->requesterWorkout;

        if (WorkoutPartnershipStatusEnum::PENDING !== $partnership->status || null === $requesterWorkout) {
            return $this->json([
                'message' => $this->translator->trans('workout_partnership.error.invalid_transition', [], 'navigation'),
            ], Response::HTTP_CONFLICT);
        }

        try {
            $draft = $this->workoutCopyService->copy($requesterWorkout, $this->authenticatedUser());
        } catch (WorkoutCopyRequiresBodyweightException) {
            return $this->json([
                'message' => $this->translator->trans('profile_connection.workout.copy.bodyweight.body', [], 'navigation'),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json([
            'draft' => $draft,
            'date' => $requesterWorkout->performedAt->format(self::DRAFT_DATE_FORMAT),
            'partnershipId' => (string) $partnership->id,
            'notice' => $this->translator->trans('workout_partnership.take_over.notice', [
                'nickname' => $partnership->currentRequesterAlias(),
            ], 'navigation'),
            'redirectUrl' => $this->generateUrl('app_workout'),
        ]);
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
