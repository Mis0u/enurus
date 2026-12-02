<?php

declare(strict_types=1);

namespace App\Tests\Functional\Repository;

use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Repository\WorkoutPartnershipRepository;
use App\Repository\WorkoutTonnageRepository;
use App\Tests\Functional\Helper\ProfileSharingTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WorkoutPartnershipRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    private WorkoutPartnershipRepository $repository;

    /**
     * @var list<User>
     */
    private array $createdUsers = [];

    protected function setUp(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager = $entityManager;

        /** @var WorkoutPartnershipRepository $repository */
        $repository = static::getContainer()->get(WorkoutPartnershipRepository::class);
        $this->repository = $repository;
    }

    protected function tearDown(): void
    {
        $this->entityManager->createQuery(
            'DELETE FROM ' . WorkoutPartnership::class . ' p WHERE p.requester IN (:users) OR p.partner IN (:users)',
        )->setParameter('users', $this->createdUsers)->execute();
        $this->entityManager->clear();

        foreach ($this->createdUsers as $user) {
            $managed = $this->entityManager->find(User::class, $user->id);
            if (null !== $managed) {
                $this->entityManager->remove($managed);
            }
        }

        $this->entityManager->flush();

        parent::tearDown();
    }

    public function testFindInvolvingWorkoutFindsTheRequesterSide(): void
    {
        $partnership = $this->createPartnership('requester-side');

        self::assertSame($partnership, $this->repository->findInvolvingWorkout($this->requesterWorkoutOf($partnership)));
    }

    public function testFindInvolvingWorkoutFindsThePartnerSide(): void
    {
        $partnership = $this->createPartnership('partner-side', WorkoutPartnershipStatusEnum::CONFIRMED);
        $partnerWorkout = $partnership->partnerWorkout ?? throw new \LogicException('No partner workout.');

        self::assertSame($partnership, $this->repository->findInvolvingWorkout($partnerWorkout));
    }

    public function testFindInvolvingWorkoutIgnoresOtherWorkouts(): void
    {
        $partnership = $this->createPartnership('other-workout');
        $requester = $partnership->requester ?? throw new \LogicException('No requester.');

        self::assertNull($this->repository->findInvolvingWorkout($this->createWorkout($requester)));
    }

    public function testFindInvolvingUserReturnsThePartnershipsOfBothRoles(): void
    {
        $sent = $this->createPartnership('both-roles');
        $me = $sent->requester ?? throw new \LogicException('No requester.');
        $received = $this->persistPartnership($this->createWorkout($this->createUser('both-roles-other')), $me);
        $this->createPartnership('both-roles-stranger');

        $found = $this->repository->findInvolvingUser($me);

        self::assertCount(2, $found);
        self::assertContains($sent, $found);
        self::assertContains($received, $found);
    }

    public function testFindPendingBetweenFindsBothDirectionsAndIgnoresAnsweredOnes(): void
    {
        $first = $this->createUser('between-first');
        $second = $this->createUser('between-second');
        $sent = $this->persistPartnership($this->createWorkout($first), $second);
        $received = $this->persistPartnership($this->createWorkout($second), $first);
        $declined = $this->persistPartnership($this->createWorkout($first), $second);
        $declined->status = WorkoutPartnershipStatusEnum::DECLINED;
        $this->persistPartnership($this->createWorkout($first), $this->createUser('between-third'));
        $this->entityManager->flush();

        $found = $this->repository->findPendingBetween($first, $second);

        self::assertCount(2, $found);
        self::assertContains($sent, $found);
        self::assertContains($received, $found);
    }

    public function testCountConfirmedWorkoutsOfCountsBothSidesButNotPendingOrDeletedWorkouts(): void
    {
        $confirmedAsRequester = $this->createPartnership('count-requester', WorkoutPartnershipStatusEnum::CONFIRMED);
        $me = $confirmedAsRequester->requester ?? throw new \LogicException('No requester.');
        $confirmedAsPartner = $this->persistPartnership($this->createWorkout($this->createUser('count-other')), $me);
        $confirmedAsPartner->status = WorkoutPartnershipStatusEnum::CONFIRMED;
        $confirmedAsPartner->partnerWorkout = $this->createWorkout($me);
        $this->persistPartnership($this->createWorkout($me), $this->createUser('count-pending'));
        $withMyWorkoutDeleted = $this->persistPartnership($this->createWorkout($me), $this->createUser('count-deleted'));
        $withMyWorkoutDeleted->status = WorkoutPartnershipStatusEnum::CONFIRMED;
        $withMyWorkoutDeleted->requesterWorkout = null;
        $this->entityManager->flush();

        self::assertSame(2, $this->repository->countConfirmedWorkoutsOf($me));
    }

    public function testTheBadgeTimelineFlagsTheWorkoutsDoneTogether(): void
    {
        $partnership = $this->createPartnership('timeline', WorkoutPartnershipStatusEnum::CONFIRMED);
        $requester = $partnership->requester ?? throw new \LogicException('No requester.');
        $soloWorkout = $this->createWorkout($requester);

        /** @var WorkoutTonnageRepository $tonnageRepository */
        $tonnageRepository = static::getContainer()->get(WorkoutTonnageRepository::class);
        $doneTogetherById = array_column($tonnageRepository->findTimelineByUser($requester), 'doneTogether', 'id');

        self::assertTrue($doneTogetherById[(string) $this->requesterWorkoutOf($partnership)->id]);
        self::assertFalse($doneTogetherById[(string) $soloWorkout->id]);
    }

    private function createPartnership(
        string $prefix,
        WorkoutPartnershipStatusEnum $status = WorkoutPartnershipStatusEnum::PENDING,
    ): WorkoutPartnership {
        $partner = $this->createUser($prefix . '-partner');
        $partnership = $this->persistPartnership($this->createWorkout($this->createUser($prefix . '-requester')), $partner);

        if (WorkoutPartnershipStatusEnum::PENDING !== $status) {
            $partnership->status = $status;
            $partnership->partnerWorkout = $this->createWorkout($partner);
            $this->entityManager->flush();
        }

        return $partnership;
    }

    private function persistPartnership(Workout $workout, User $partner): WorkoutPartnership
    {
        $partnership = new WorkoutPartnership($workout, $partner, new \DateTimeImmutable());
        $this->entityManager->persist($partnership);
        $this->entityManager->flush();

        return $partnership;
    }

    private function createWorkout(User $owner): Workout
    {
        $workout = new Workout();
        $workout->owner = $owner;
        $workout->performedAt = new \DateTimeImmutable('2026-12-02 18:00:00');
        $this->entityManager->persist($workout);
        $this->entityManager->flush();

        return $workout;
    }

    private function createUser(string $name): User
    {
        $user = ProfileSharingTestHelper::createSearchableUser(
            $this->entityManager,
            $name . '-partnership@test.com',
            substr('Wp' . str_replace('-', '', $name), 0, User::NICKNAME_MAX_LENGTH),
            ProfileSharingTestHelper::uniqueShareCode(),
        );
        $this->createdUsers[] = $user;

        return $user;
    }

    private function requesterWorkoutOf(WorkoutPartnership $partnership): Workout
    {
        return $partnership->requesterWorkout ?? throw new \LogicException('No requester workout.');
    }
}
