<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\WorkoutPartnership;

use App\Entity\WorkoutPartnership;
use App\Service\Email\EmailInterface;
use App\Service\WorkoutPartnership\WorkoutPartnershipRequestNotifier;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Contracts\Translation\TranslatorInterface;

final class WorkoutPartnershipRequestNotifierTest extends TestCase
{
    use CreatesWorkoutPartnershipsTrait;

    private const string TEMPLATE = 'emails/workout_partnership_request.html.twig';

    public function testEmailsThePartnerInTheirLanguage(): void
    {
        $partnership = $this->createPartnershipFor(partnerWantsEmails: true);
        $this->partnerOf($partnership)->locale = 'de';

        $emailService = $this->createMock(EmailInterface::class);
        $emailService->expects(self::once())
            ->method('createEmail')
            ->with(
                'lina@test.com',
                'workout_partnership.email.request.subject',
                [
                    'requesterNickname' => 'Max',
                    'performedAt' => $this->requesterWorkoutOf($partnership)->performedAt,
                    'partnershipId' => '',
                    'locale' => 'de',
                ],
                self::TEMPLATE,
                'de',
            )
            ->willReturn(new TemplatedEmail());
        $emailService->expects(self::once())->method('sendEmail');

        $this->createNotifier($emailService)->notify($partnership);
    }

    public function testSendsNothingWhenThePartnerTurnedTheseEmailsOff(): void
    {
        $emailService = $this->createMock(EmailInterface::class);
        $emailService->expects(self::never())->method('sendEmail');

        $this->createNotifier($emailService)->notify($this->createPartnershipFor(partnerWantsEmails: false));
    }

    public function testASendingFailureNeverReachesTheCaller(): void
    {
        $emailService = $this->createStub(EmailInterface::class);
        $emailService->method('createEmail')->willReturn(new TemplatedEmail());
        $emailService->method('sendEmail')->willThrowException(new TransportException('down'));

        $this->createNotifier($emailService)->notify($this->createPartnershipFor(partnerWantsEmails: true));

        $this->expectNotToPerformAssertions();
    }

    private function createPartnershipFor(bool $partnerWantsEmails): WorkoutPartnership
    {
        $partnership = $this->createPartnership();
        $this->partnerOf($partnership)->emailOnConnectionRequest = $partnerWantsEmails;

        return $partnership;
    }

    private function createNotifier(EmailInterface $emailService): WorkoutPartnershipRequestNotifier
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new WorkoutPartnershipRequestNotifier($emailService, $translator, new NullLogger());
    }
}
