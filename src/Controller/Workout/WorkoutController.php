<?php

declare(strict_types=1);

namespace App\Controller\Workout;

use App\Constraint\ImageConstraints;
use App\Controller\Trait\NotifiesBadgeUnlockTrait;
use App\Controller\Trait\NotifiesGoalAchievementTrait;
use App\Controller\Trait\NotifiesRegularityGoalAchievementTrait;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\Workout\WorkoutMoodEnum;
use App\Form\WorkoutType;
use App\Repository\FeatureSettingRepository;
use App\Service\Badge\BadgeLabelFormatter;
use App\Service\Badge\BadgeSyncService;
use App\Service\Goal\GoalAchievementDetector;
use App\Service\Goal\GoalCardFormatter;
use App\Service\RegularityGoal\RegularityGoalAchievementDetector;
use App\Service\Utils\WeightConverterService;
use App\Service\Workout\BodyweightSnapshotService;
use App\Service\WorkoutPartnership\WorkoutPartnerSubmissionHandler;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
final class WorkoutController extends AbstractController
{
    use NotifiesBadgeUnlockTrait;
    use NotifiesGoalAchievementTrait;
    use NotifiesRegularityGoalAchievementTrait;

    public function __construct(
        private readonly WeightConverterService $weightConverterService,
        private readonly BodyweightSnapshotService $bodyweightSnapshotService,
        private readonly GoalAchievementDetector $goalAchievementDetector,
        private readonly GoalCardFormatter $goalCardFormatter,
        private readonly RegularityGoalAchievementDetector $regularityGoalAchievementDetector,
        private readonly BadgeSyncService $badgeSyncService,
        private readonly BadgeLabelFormatter $badgeLabelFormatter,
        private readonly EntityManagerInterface $em,
        private readonly FeatureSettingRepository $featureSettingRepository,
        private readonly TranslatorInterface $translator,
        private readonly WorkoutPartnerSubmissionHandler $partnerSubmissionHandler,
    ) {
    }

    #[Route(path: [
        'fr' => '/enregistre-seance',
        'en' => '/log-workout',
        'it' => '/registra-allenamento',
        'es' => '/registrar-entrenamiento',
        'pt' => '/registar-treino',
        'de' => '/training-erfassen',
        'nl' => '/training-vastleggen',
        'pl' => '/zapisz-trening',
    ], name: 'app_workout')]
    public function __invoke(
        Request $request,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $form = $this->createForm(WorkoutType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Workout $workout */
            $workout = $form->getData();

            if ($this->bodyweightSnapshotService->hasNewSetWithoutBodyweight($workout, $user)) {
                return $this->handleInvalidForm($request, 'workout.search_exercise.bodyweight_required');
            }

            return $this->handleValidForm($form, $user, $request);
        }

        if ($form->isSubmitted() && ! $form->isValid()) {
            return $this->handleInvalidForm($request);
        }

        return $this->render('workout/create/index.html.twig', [
            'user' => $user,
            'form' => $form->createView(),
            'imageMaxSizeBytes' => ImageConstraints::MAX_SIZE_BYTES,
            'imageAllowedMimeTypes' => ImageConstraints::ALLOWED_MIME_TYPES,
            'photoUploadEnabled' => $this->featureSettingRepository->isWorkoutPhotoUploadEnabled(),
            'moods' => WorkoutMoodEnum::cases(),
        ]);
    }

    /**
     * @param FormInterface<Workout|null> $form
     */
    private function handleValidForm(
        FormInterface $form,
        User $user,
        Request $request,
    ): Response {
        /** @var Workout $workout */
        $workout = $form->getData();
        $workout->owner = $user;
        $takeOver = $this->partnerSubmissionHandler->findTakeOver($form);
        // Séance reprise d'une demande : même jour que celle du demandeur, quoi qu'ait saisi le
        // formulaire (les deux séances d'une séance à deux sont toujours du même jour).
        $workout->performedAt = $this->stampCurrentTime($takeOver?->requesterWorkout->performedAt ?? $workout->performedAt);
        $this->weightConverterService->convertWorkoutSetsToKg($workout, $user->unitOfMeasure);
        $this->bodyweightSnapshotService->apply($workout, $user);

        $this->em->persist($workout);
        $this->em->flush();

        $this->addFlash('success', $this->translator->trans('workout.flash.created', [], 'navigation'));
        $this->savePartner($form, $workout, $takeOver);
        $this->notifyGoalAchievements($user, $workout, $this->goalAchievementDetector, $this->goalCardFormatter);
        $this->notifyRegularityGoalAchievements($user, $this->regularityGoalAchievementDetector);
        $this->notifyBadgeUnlocks($this->badgeSyncService->sync($user, $workout), $user, $this->badgeLabelFormatter);

        if ($request->isXmlHttpRequest()) {
            return $this->jsonSuccessResponse($workout, $request);
        }

        return $this->redirectToRoute('app_dashboard');
    }

    /**
     * @param FormInterface<Workout|null> $form
     */
    private function savePartner(FormInterface $form, Workout $workout, ?WorkoutPartnership $takeOver): void
    {
        $warningKey = $this->partnerSubmissionHandler->apply($form, $workout, $takeOver);

        if (null !== $warningKey) {
            $this->addFlash('error', $this->translator->trans($warningKey, [], 'navigation'));
        }
    }

    /**
     * Le champ date du formulaire n'a pas de sélecteur d'heure : `DateType` reconstruit
     * `performedAt` à minuit pile. On y substitue l'heure réelle de l'enregistrement pour que
     * plusieurs séances loguées le même jour se trient par ordre d'ajout plutôt que de partager
     * toutes minuit (ordre alors indéfini côté tri DESC).
     */
    private function stampCurrentTime(\DateTimeImmutable $performedAt): \DateTimeImmutable
    {
        $now = new \DateTimeImmutable();

        return $performedAt->setTime(
            (int) $now->format('H'),
            (int) $now->format('i'),
            (int) $now->format('s'),
        );
    }

    private function handleInvalidForm(Request $request, string $translationKey = 'workout.error.validation'): Response
    {
        $errorMessage = $this->translator->trans($translationKey, [], 'navigation');

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(
                [
                    'error' => $errorMessage,
                ],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $this->addFlash('error', $errorMessage);

        return $this->redirectToRoute('app_workout', [
            '_locale' => $request->getLocale(),
        ]);
    }

    private function jsonSuccessResponse(Workout $workout, Request $request): JsonResponse
    {
        if (null === $workout->id) {
            throw new \LogicException('Workout id cannot be null after persist.');
        }

        return new JsonResponse([
            'id' => $workout->id->toRfc4122(),
            'redirectUrl' => $this->generateUrl('app_workout_show', [
                '_locale' => $request->getLocale(),
                'id' => $workout->id->toRfc4122(),
            ]),
        ]);
    }
}
