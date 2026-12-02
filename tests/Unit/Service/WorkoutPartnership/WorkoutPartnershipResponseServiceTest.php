<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\WorkoutPartnership;

use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Exception\WorkoutPartnership\WorkoutPartnershipFailureReasonEnum;
use App\Repository\WorkoutPartnershipRepository;
use App\Service\WorkoutPartnership\WorkoutPartnershipResponseService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class WorkoutPartnershipResponseServiceTest extends TestCase
{
    use CreatesWorkoutPartnershipsTrait;

    private const string NOW = '2026-12-02 21:00:00';

    public function testLinkingAWorkoutOfTheSameDayConfirmsThePartnership(): void
    {
        $partnership = $this->createPartnership();
        $partnerWorkout = $this->createWorkout($this->partnerOf($partnership), '2026-12-02 07:30:00');
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('flush');

        $this->createService($entityManager)->link($partnership, $partnerWorkout);

        self::assertSame(WorkoutPartnershipStatusEnum::CONFIRMED, $partnership->status);
        self::assertSame($partnerWorkout, $partnership->partnerWorkout);
        self::assertEquals(new \DateTimeImmutable(self::NOW), $partnership->respondedAt);
    }

    public function testLinkingRefreshesTheAliasesOfBothParties(): void
    {
        $partnership = $this->createPartnership();
        $this->partnerOf($partnership)->nickname = 'LinaFit';

        $this->createService()->link($partnership, $this->createWorkout($this->partnerOf($partnership)));

        self::assertSame('LinaFit', $partnership->partnerAlias);
    }

    public function testRejectsLinkingAWorkoutThatDoesNotBelongToThePartner(): void
    {
        $partnership = $this->createPartnership();

        $this->assertLinkFailsWith(
            WorkoutPartnershipFailureReasonEnum::NOT_PARTNER_WORKOUT,
            $partnership,
            $this->createWorkout($this->createUser('Hugo')),
        );
    }

    public function testRejectsLinkingAWorkoutOfAnotherDay(): void
    {
        $partnership = $this->createPartnership();

        $this->assertLinkFailsWith(
            WorkoutPartnershipFailureReasonEnum::DIFFERENT_DAY,
            $partnership,
            $this->createWorkout($this->partnerOf($partnership), '2026-12-03 00:30:00'),
        );
    }

    public function testRejectsLinkingAWorkoutAlreadyInvolvedInAnotherPartnership(): void
    {
        $partnership = $this->createPartnership();

        $this->assertLinkFailsWith(
            WorkoutPartnershipFailureReasonEnum::WORKOUT_ALREADY_LINKED,
            $partnership,
            $this->createWorkout($this->partnerOf($partnership)),
            $this->createPartnership(WorkoutPartnershipStatusEnum::WITHDRAWN),
        );
    }

    public function testDecliningAPendingPartnershipMarksItDeclined(): void
    {
        $partnership = $this->createPartnership();

        $this->createService()->decline($partnership);

        self::assertSame(WorkoutPartnershipStatusEnum::DECLINED, $partnership->status);
        self::assertEquals(new \DateTimeImmutable(self::NOW), $partnership->respondedAt);
    }

    public function testWithdrawingAConfirmedPartnershipMarksItWithdrawn(): void
    {
        $partnership = $this->createPartnership(WorkoutPartnershipStatusEnum::CONFIRMED);

        $this->createService()->withdraw($partnership);

        self::assertSame(WorkoutPartnershipStatusEnum::WITHDRAWN, $partnership->status);
        self::assertEquals(new \DateTimeImmutable(self::NOW), $partnership->respondedAt);
    }

    public function testCancellingAPendingPartnershipRemovesIt(): void
    {
        $partnership = $this->createPartnership();
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('remove')->with($partnership);
        $entityManager->expects(self::once())->method('flush');

        $this->createService($entityManager)->cancel($partnership);
    }

    /**
     * @return iterable<string, array{string, WorkoutPartnershipStatusEnum}>
     */
    public static function invalidTransitions(): iterable
    {
        yield 'link a confirmed one' => ['link', WorkoutPartnershipStatusEnum::CONFIRMED];
        yield 'link a declined one' => ['link', WorkoutPartnershipStatusEnum::DECLINED];
        yield 'decline a confirmed one' => ['decline', WorkoutPartnershipStatusEnum::CONFIRMED];
        yield 'withdraw a pending one' => ['withdraw', WorkoutPartnershipStatusEnum::PENDING];
        yield 'withdraw a withdrawn one' => ['withdraw', WorkoutPartnershipStatusEnum::WITHDRAWN];
        yield 'cancel a confirmed one' => ['cancel', WorkoutPartnershipStatusEnum::CONFIRMED];
    }

    #[DataProvider('invalidTransitions')]
    public function testRejectsAnInvalidTransition(string $action, WorkoutPartnershipStatusEnum $status): void
    {
        $partnership = $this->createPartnership($status);
        $service = $this->createService();
        $partnerWorkout = $this->createWorkout($this->partnerOf($partnership));

        $this->assertFailsWith(
            WorkoutPartnershipFailureReasonEnum::INVALID_TRANSITION,
            static fn () => match ($action) {
                'link' => $service->link($partnership, $partnerWorkout),
                'decline' => $service->decline($partnership),
                'withdraw' => $service->withdraw($partnership),
                default => $service->cancel($partnership),
            },
        );
    }

    private function assertLinkFailsWith(
        WorkoutPartnershipFailureReasonEnum $reason,
        WorkoutPartnership $partnership,
        Workout $partnerWorkout,
        ?WorkoutPartnership $existing = null,
    ): void {
        $service = $this->createService(existing: $existing);

        $this->assertFailsWith($reason, static fn () => $service->link($partnership, $partnerWorkout));
    }

    private function createService(
        ?EntityManagerInterface $entityManager = null,
        ?WorkoutPartnership $existing = null,
    ): WorkoutPartnershipResponseService {
        $repository = $this->createStub(WorkoutPartnershipRepository::class);
        $repository->method('findInvolvingWorkout')->willReturn($existing);

        return new WorkoutPartnershipResponseService(
            $repository,
            $entityManager ?? $this->createStub(EntityManagerInterface::class),
            new MockClock(self::NOW),
        );
    }
}
