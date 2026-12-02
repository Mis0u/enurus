<?php

declare(strict_types=1);

namespace App\Controller\WorkoutPartnership;

use App\Controller\Trait\ValidatesFormCsrfTokenTrait;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Exception\WorkoutPartnership\WorkoutPartnershipException;
use App\Repository\WorkoutRepository;
use App\Security\Voter\WorkoutPartnershipVoter;
use App\Service\WorkoutPartnership\WorkoutPartnershipFailureMessageResolver;
use App\Service\WorkoutPartnership\WorkoutPartnershipResponseService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Le partenaire relie l'une de ses séances du même jour à la demande reçue. La séance choisie
 * vient du formulaire : `WorkoutPartnershipResponseService::link()` revérifie qu'elle est bien à
 * lui, du bon jour et libre.
 */
#[Route(path: [
    'fr' => '/connexions/seances-a-deux/{id}/relier',
    'en' => '/connections/workouts-together/{id}/link',
    'it' => '/connessioni/allenamenti-in-coppia/{id}/collega',
    'es' => '/conexiones/entrenamientos-en-pareja/{id}/vincular',
    'pt' => '/conexoes/treinos-a-dois/{id}/ligar',
    'de' => '/verbindungen/gemeinsame-trainings/{id}/verknuepfen',
    'nl' => '/verbindingen/samen-trainen/{id}/koppelen',
    'pl' => '/polaczenia/wspolne-treningi/{id}/polacz',
], name: 'app_workout_partnership_link', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
final class WorkoutPartnershipLinkController extends AbstractController
{
    use ValidatesFormCsrfTokenTrait;

    public const string CSRF_TOKEN_PREFIX = 'workout_partnership_link_';

    public const string WORKOUT_FIELD = 'workoutId';

    public function __construct(
        private readonly WorkoutPartnershipResponseService $responseService,
        private readonly WorkoutRepository $workoutRepository,
        private readonly WorkoutPartnershipFailureMessageResolver $messageResolver,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[IsGranted(WorkoutPartnershipVoter::RESPOND, subject: 'partnership')]
    public function __invoke(Request $request, WorkoutPartnership $partnership): Response
    {
        $this->denyUnlessValidFormCsrfToken($request, self::CSRF_TOKEN_PREFIX . $partnership->id);

        try {
            $this->responseService->link($partnership, $this->chosenWorkout($request));
            $this->addFlash('success', $this->translator->trans('workout_partnership.flash.linked', [
                'nickname' => $partnership->currentRequesterAlias(),
            ], 'navigation'));
        } catch (WorkoutPartnershipException $exception) {
            $this->addFlash('error', $this->messageResolver->forFailure($exception));
        }

        return $this->redirectToRoute('app_profile_connection_list');
    }

    private function chosenWorkout(Request $request): Workout
    {
        $workout = $this->workoutRepository->find($request->request->getString(self::WORKOUT_FIELD));

        if (! $workout instanceof Workout) {
            throw $this->createNotFoundException('Unknown workout.');
        }

        return $workout;
    }
}
