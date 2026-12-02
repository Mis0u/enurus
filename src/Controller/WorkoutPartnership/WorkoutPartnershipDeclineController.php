<?php

declare(strict_types=1);

namespace App\Controller\WorkoutPartnership;

use App\Controller\Trait\ValidatesFormCsrfTokenTrait;
use App\Entity\WorkoutPartnership;
use App\Exception\WorkoutPartnership\WorkoutPartnershipException;
use App\Security\Voter\WorkoutPartnershipVoter;
use App\Service\WorkoutPartnership\WorkoutPartnershipFailureMessageResolver;
use App\Service\WorkoutPartnership\WorkoutPartnershipResponseService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: [
    'fr' => '/connexions/seances-a-deux/{id}/refuser',
    'en' => '/connections/workouts-together/{id}/decline',
    'it' => '/connessioni/allenamenti-in-coppia/{id}/rifiuta',
    'es' => '/conexiones/entrenamientos-en-pareja/{id}/rechazar',
    'pt' => '/conexoes/treinos-a-dois/{id}/recusar',
    'de' => '/verbindungen/gemeinsame-trainings/{id}/ablehnen',
    'nl' => '/verbindingen/samen-trainen/{id}/weigeren',
    'pl' => '/polaczenia/wspolne-treningi/{id}/odrzuc',
], name: 'app_workout_partnership_decline', methods: ['POST'])]
#[IsGranted('ROLE_USER')]
final class WorkoutPartnershipDeclineController extends AbstractController
{
    use ValidatesFormCsrfTokenTrait;

    public const string CSRF_TOKEN_PREFIX = 'workout_partnership_decline_';

    public function __construct(
        private readonly WorkoutPartnershipResponseService $responseService,
        private readonly WorkoutPartnershipFailureMessageResolver $messageResolver,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[IsGranted(WorkoutPartnershipVoter::RESPOND, subject: 'partnership')]
    public function __invoke(Request $request, WorkoutPartnership $partnership): Response
    {
        $this->denyUnlessValidFormCsrfToken($request, self::CSRF_TOKEN_PREFIX . $partnership->id);

        try {
            $this->responseService->decline($partnership);
            $this->addFlash('success', $this->translator->trans('workout_partnership.flash.declined', [
                'nickname' => $partnership->currentRequesterAlias(),
            ], 'navigation'));
        } catch (WorkoutPartnershipException $exception) {
            $this->addFlash('error', $this->messageResolver->forFailure($exception));
        }

        return $this->redirectToRoute('app_profile_connection_list');
    }
}
