<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\WorkoutPartnership;

use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Repository\WorkoutPartnershipRepository;
use App\Service\WorkoutPartnership\WorkoutPartnershipCleaner;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class WorkoutPartnershipCleanerTest extends TestCase
{
    use CreatesWorkoutPartnershipsTrait;

    public function testDeletingTheWorkoutOfAPendingRequestRemovesTheRequest(): void
    {
        $partnership = $this->createPartnership();
        $entityManager = $this->expectRemovalOf($partnership);

        $this->createCleaner($entityManager, [$partnership])->detachWorkout($this->requesterWorkoutOf($partnership));
    }

    public function testDeletingOneWorkoutOfAConfirmedPartnershipKeepsTheMentionOnTheOther(): void
    {
        $partnership = $this->createConfirmedPartnership();
        $entityManager = $this->expectNoRemoval();

        $this->createCleaner($entityManager, [$partnership])->detachWorkout($this->requesterWorkoutOf($partnership));

        self::assertNull($partnership->requesterWorkout);
        self::assertNotNull($partnership->partnerWorkout);
    }

    public function testDeletingTheLastRemainingWorkoutRemovesThePartnership(): void
    {
        $partnership = $this->createConfirmedPartnership();
        $partnership->requesterWorkout = null;
        $partnerWorkout = $partnership->partnerWorkout ?? throw new \LogicException('No partner workout.');
        $entityManager = $this->expectRemovalOf($partnership);

        $this->createCleaner($entityManager, [$partnership])->detachWorkout($partnerWorkout);
    }

    public function testDeletingAWorkoutWithoutPartnershipDoesNothing(): void
    {
        $entityManager = $this->expectNoRemoval();

        $this->createCleaner($entityManager, [])->detachWorkout($this->createWorkout($this->createUser('Max')));
    }

    public function testDeletingAnAccountRemovesItsPendingRequests(): void
    {
        $partnership = $this->createPartnership();
        $entityManager = $this->expectRemovalOf($partnership);

        $this->createCleaner($entityManager, [$partnership])->detachUser($this->partnerOf($partnership));
    }

    public function testDeletingAnAccountFreezesItsAliasOnTheConfirmedPartnershipsOfOthers(): void
    {
        $partnership = $this->createConfirmedPartnership();
        $requester = $this->requesterOf($partnership);
        $requester->nickname = 'MaxPower';
        $entityManager = $this->expectNoRemoval();

        $this->createCleaner($entityManager, [$partnership])->detachUser($requester);

        self::assertNull($partnership->requester);
        self::assertSame('MaxPower', $partnership->requesterAlias);
    }

    public function testEndingAConnectionRemovesThePendingRequestsBetweenBothUsers(): void
    {
        $partnership = $this->createPartnership();
        $entityManager = $this->expectRemovalOf($partnership);

        $this->createCleaner($entityManager, [$partnership])
            ->cancelPendingBetween($this->requesterOf($partnership), $this->partnerOf($partnership));
    }

    private function createConfirmedPartnership(): WorkoutPartnership
    {
        $partnership = $this->createPartnership(WorkoutPartnershipStatusEnum::CONFIRMED);
        $partnership->partnerWorkout = $this->createWorkout($this->partnerOf($partnership));

        return $partnership;
    }

    private function expectRemovalOf(WorkoutPartnership $partnership): EntityManagerInterface
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('remove')->with($partnership);
        $entityManager->expects(self::never())->method('flush');

        return $entityManager;
    }

    private function expectNoRemoval(): EntityManagerInterface
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('remove');
        $entityManager->expects(self::never())->method('flush');

        return $entityManager;
    }

    /**
     * Le cleaner ne flushe jamais : il s'insère dans la transaction de l'appelant (suppression de
     * séance, de compte, révocation de connexion).
     *
     * @param list<WorkoutPartnership> $partnerships
     */
    private function createCleaner(EntityManagerInterface $entityManager, array $partnerships): WorkoutPartnershipCleaner
    {
        $repository = $this->createStub(WorkoutPartnershipRepository::class);
        $repository->method('findInvolvingWorkout')->willReturn($partnerships[0] ?? null);
        $repository->method('findInvolvingUser')->willReturn($partnerships);
        $repository->method('findPendingBetween')->willReturn($partnerships);

        return new WorkoutPartnershipCleaner($repository, $entityManager);
    }
}
