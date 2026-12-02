<?php

declare(strict_types=1);

namespace App\Service\WorkoutPartnership;

use App\Entity\User;
use App\Entity\Workout;
use App\Exception\WorkoutPartnership\WorkoutPartnershipException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormInterface;

/**
 * Applique le champ « Faite avec » d'un formulaire de séance déjà enregistrée. Un refus du
 * service ne fait jamais perdre la séance : il est loggé et signalé à l'appelant, qui prévient
 * l'utilisateur.
 */
final readonly class WorkoutPartnerSubmissionHandler
{
    public const string FIELD = 'partner';

    public function __construct(
        private WorkoutPartnershipRequestService $requestService,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @template TData
     *
     * @param FormInterface<TData> $form
     *
     * @return bool false si le partenaire n'a pas pu être enregistré
     */
    public function apply(FormInterface $form, Workout $workout): bool
    {
        if (! $form->has(self::FIELD)) {
            return true;
        }

        $partner = $form->get(self::FIELD)->getData();

        try {
            $this->requestService->replace($workout, $partner instanceof User ? $partner : null);
        } catch (WorkoutPartnershipException $exception) {
            $this->logger->warning('The workout partner could not be saved.', [
                'workoutId' => $workout->id,
                'reason' => $exception->reason->value,
            ]);

            return false;
        }

        return true;
    }
}
