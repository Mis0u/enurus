<?php

declare(strict_types=1);

namespace App\Service\WorkoutPartnership;

use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Exception\WorkoutPartnership\WorkoutPartnershipException;
use App\Repository\WorkoutPartnershipRepository;
use App\Security\Voter\WorkoutPartnershipVoter;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Applique les champs de séance à deux d'un formulaire de séance déjà enregistrée : la séance
 * reprise d'une demande reçue (`partnership`, création seulement) est reliée à cette demande,
 * sinon le partenaire choisi (`partner`) reçoit une demande. Un refus ne fait jamais perdre la
 * séance : il est loggé et l'appelant prévient l'utilisateur.
 */
final readonly class WorkoutPartnerSubmissionHandler
{
    public const string PARTNER_FIELD = 'partner';

    public const string TAKE_OVER_FIELD = 'partnership';

    public function __construct(
        private WorkoutPartnershipRequestService $requestService,
        private WorkoutPartnershipResponseService $responseService,
        private WorkoutPartnershipRepository $partnershipRepository,
        private AuthorizationCheckerInterface $authorizationChecker,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * La demande dont la séance soumise est la reprise, si elle attend encore la réponse de
     * l'utilisateur. Sa séance doit alors prendre la date de celle du demandeur.
     *
     * @template TData
     *
     * @param FormInterface<TData> $form
     */
    public function findTakeOver(FormInterface $form): ?WorkoutPartnership
    {
        $partnershipId = $this->takeOverId($form);
        $partnership = null === $partnershipId ? null : $this->partnershipRepository->find($partnershipId);

        if (null === $partnership || WorkoutPartnershipStatusEnum::PENDING !== $partnership->status) {
            return null;
        }

        return $this->authorizationChecker->isGranted(WorkoutPartnershipVoter::RESPOND, $partnership) ? $partnership : null;
    }

    /**
     * @template TData
     *
     * @param FormInterface<TData> $form
     *
     * @return ?string clé de traduction (domaine `navigation`) de l'avertissement à afficher, null si
     *                 tout a été enregistré
     */
    public function apply(FormInterface $form, Workout $workout, ?WorkoutPartnership $takeOver = null): ?string
    {
        if (null !== $takeOver) {
            return $this->linkTakeOver($takeOver, $workout);
        }

        if (null !== $this->takeOverId($form)) {
            return 'workout.partner.flash.take_over_unavailable';
        }

        return $this->replacePartner($form, $workout);
    }

    private function linkTakeOver(WorkoutPartnership $takeOver, Workout $workout): ?string
    {
        try {
            $this->responseService->link($takeOver, $workout);
        } catch (WorkoutPartnershipException $exception) {
            $this->logFailure($workout, $exception);

            return 'workout.partner.flash.take_over_unavailable';
        }

        return null;
    }

    /**
     * @template TData
     *
     * @param FormInterface<TData> $form
     */
    private function replacePartner(FormInterface $form, Workout $workout): ?string
    {
        if (! $form->has(self::PARTNER_FIELD)) {
            return null;
        }

        $partner = $form->get(self::PARTNER_FIELD)->getData();

        try {
            $this->requestService->replace($workout, $partner instanceof User ? $partner : null);
        } catch (WorkoutPartnershipException $exception) {
            $this->logFailure($workout, $exception);

            return 'workout.partner.flash.request_failed';
        }

        return null;
    }

    /**
     * @template TData
     *
     * @param FormInterface<TData> $form
     */
    private function takeOverId(FormInterface $form): ?string
    {
        $partnershipId = $form->has(self::TAKE_OVER_FIELD) ? $form->get(self::TAKE_OVER_FIELD)->getData() : null;

        return \is_string($partnershipId) && Uuid::isValid($partnershipId) ? $partnershipId : null;
    }

    private function logFailure(Workout $workout, WorkoutPartnershipException $exception): void
    {
        $this->logger->warning('The workout partner could not be saved.', [
            'workoutId' => $workout->id,
            'reason' => $exception->reason->value,
        ]);
    }
}
