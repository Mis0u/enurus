<?php

declare(strict_types=1);

namespace App\Controller\ProfileConnection;

use App\Controller\Trait\ResolvesConnectionWorkoutTrait;
use App\Controller\Trait\ValidatesDeleteRequestTrait;
use App\Entity\ProfileConnection;
use App\Entity\Workout;
use App\Exception\ProfileSharing\WorkoutCopyRequiresBodyweightException;
use App\Security\Voter\ProfileConnectionVoter;
use App\Service\ProfileSharing\WorkoutCopy\WorkoutCopyService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Copie une séance d'une connexion : complète la bibliothèque de celui qui copie et lui renvoie le
 * brouillon qui pré-remplira « Enregistrer une séance », avec le texte du bandeau affiché à
 * l'arrivée (`notice`). Le navigateur l'enregistre (écrasant une saisie en cours) puis suit
 * `redirectUrl`.
 */
#[Route(path: [
    'fr' => '/connexions/{id}/seances/{workoutId}/copier',
    'en' => '/connections/{id}/workouts/{workoutId}/copy',
    'it' => '/connessioni/{id}/allenamenti/{workoutId}/copia',
    'es' => '/conexiones/{id}/entrenamientos/{workoutId}/copiar',
    'pt' => '/conexoes/{id}/treinos/{workoutId}/copiar',
    'de' => '/verbindungen/{id}/trainings/{workoutId}/kopieren',
    'nl' => '/verbindingen/{id}/trainingen/{workoutId}/kopieren',
    'pl' => '/polaczenia/{id}/treningi/{workoutId}/kopiuj',
], name: 'app_profile_connection_workout_copy', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
final class ProfileConnectionWorkoutCopyController extends AbstractController
{
    use ResolvesConnectionWorkoutTrait;
    use ValidatesDeleteRequestTrait;

    public const string CSRF_TOKEN_PREFIX = 'profile_connection_workout_copy_';

    public function __construct(
        private readonly WorkoutCopyService $workoutCopyService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[IsGranted(ProfileConnectionVoter::VIEW_WORKOUTS, subject: 'connection')]
    public function __invoke(
        Request $request,
        ProfileConnection $connection,
        #[MapEntity(id: 'workoutId')]
        Workout $workout,
    ): JsonResponse {
        if ($response = $this->denyUnlessXmlHttpRequest($request)) {
            return $response;
        }

        $viewer = $this->authenticatedViewer();
        $subject = $this->denyUnlessWorkoutOfCounterpart($connection, $viewer, $workout);
        $this->denyUnlessValidCsrfToken($request, self::CSRF_TOKEN_PREFIX . $workout->id);

        try {
            $draft = $this->workoutCopyService->copy($workout, $viewer);
        } catch (WorkoutCopyRequiresBodyweightException) {
            return $this->json([
                'message' => $this->translator->trans('profile_connection.workout.copy.bodyweight.body', [], 'navigation'),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json([
            'draft' => $draft,
            'notice' => $this->translator->trans('profile_connection.workout.copy.notice', [
                'nickname' => $subject->nickname,
            ], 'navigation'),
            'redirectUrl' => $this->generateUrl('app_workout'),
        ]);
    }
}
