<?php

declare(strict_types=1);

namespace App\Service\WorkoutPartnership;

use App\Entity\WorkoutPartnership;
use App\Service\Email\EmailInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Prévient le partenaire désigné, dans sa langue, sauf s'il a coupé les emails de demande de
 * connexion (même interrupteur, décision actée). Un échec d'envoi est loggé, jamais remonté : la
 * demande est déjà enregistrée et reste visible dans l'application.
 *
 * Non `final` : doublé par `WorkoutPartnershipRequestServiceTest`.
 */
readonly class WorkoutPartnershipRequestNotifier
{
    private const string TEMPLATE = 'emails/workout_partnership_request.html.twig';

    public function __construct(
        private EmailInterface $emailService,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
    ) {
    }

    public function notify(WorkoutPartnership $partnership): void
    {
        if (true !== $partnership->partner?->emailOnConnectionRequest) {
            return;
        }

        try {
            $this->emailService->sendEmail($this->createEmail($partnership));
        } catch (TransportExceptionInterface $exception) {
            $this->logger->error('Failed to send the workout partnership request email.', [
                'partnershipId' => $partnership->id,
                'exception' => $exception,
            ]);
        }
    }

    private function createEmail(WorkoutPartnership $partnership): TemplatedEmail
    {
        $partner = $partnership->partner ?? throw new \LogicException('A pending partnership always has a partner.');
        $requesterWorkout = $partnership->requesterWorkout
            ?? throw new \LogicException('A pending partnership always has its requester workout.');

        return $this->emailService->createEmail(
            $partner->email,
            $this->translator->trans('workout_partnership.email.request.subject', [
                'nickname' => $partnership->requesterAlias,
            ], 'navigation', $partner->locale),
            [
                'requesterNickname' => $partnership->requesterAlias,
                'performedAt' => $requesterWorkout->performedAt,
                'partnershipId' => (string) $partnership->id,
                'locale' => $partner->locale,
            ],
            self::TEMPLATE,
            $partner->locale,
        );
    }
}
