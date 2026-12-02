<?php

declare(strict_types=1);

namespace App\Tests\Functional\Service\WorkoutPartnership;

use App\Entity\ProfileConnection;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\ProfileConnection\ProfileConnectionStatusEnum;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Service\Entity\AccountDeletionService;
use App\Service\ProfileSharing\ProfileConnectionResponseService;
use App\Service\WorkoutPartnership\WorkoutPartnershipCleaner;
use App\Tests\Functional\Helper\ProfileSharingTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Ce que deviennent les séances à deux quand une séance, un compte ou une connexion disparaît,
 * contre la vraie base (clés étrangères `SET NULL` comprises).
 */
final class WorkoutPartnershipLifecycleTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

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
    }

    protected function tearDown(): void
    {
        $this->entityManager->clear();
        $this->entityManager->createQuery('DELETE FROM ' . WorkoutPartnership::class . ' p WHERE p.requesterAlias LIKE :prefix')
            ->setParameter('prefix', 'Life%')
            ->execute();

        foreach ($this->createdUsers as $user) {
            $managed = $this->entityManager->find(User::class, $user->id);
            if (null !== $managed) {
                $this->entityManager->remove($managed);
            }
        }

        $this->entityManager->flush();

        parent::tearDown();
    }

    public function testDeletingTheRequesterWorkoutKeepsTheMentionOnThePartnerWorkout(): void
    {
        [$partnership, $requesterWorkout, $partnerWorkout] = $this->createConfirmedPartnership('wk');
        $cleaner = $this->service(WorkoutPartnershipCleaner::class);

        $cleaner->detachWorkout($requesterWorkout);
        $this->entityManager->remove($requesterWorkout);
        $this->entityManager->flush();

        $reloaded = $this->reload($partnership);
        self::assertNull($reloaded->requesterWorkout);
        self::assertSame($partnerWorkout->id?->toRfc4122(), $reloaded->partnerWorkout?->id?->toRfc4122());
        self::assertSame(WorkoutPartnershipStatusEnum::CONFIRMED, $reloaded->status);
    }

    public function testDeletingAnAccountFreezesItsAliasAndRemovesItsPendingRequests(): void
    {
        [$confirmed, , $partnerWorkout] = $this->createConfirmedPartnership('acc');
        $requester = $confirmed->requester ?? throw new \LogicException('No requester.');
        $pending = $this->persistPartnership($this->createWorkout($this->createUser('acc-other')), $requester);
        $pendingId = $this->idOf($pending);
        $requester->nickname = 'LifeAccRenamed';
        $this->entityManager->flush();
        $this->entityManager->clear();

        $this->service(AccountDeletionService::class)->deleteImmediately($this->reloadUser($requester));

        $reloaded = $this->reload($confirmed);
        self::assertNull($reloaded->requester);
        self::assertNull($reloaded->requesterWorkout);
        self::assertSame('LifeAccRenamed', $reloaded->requesterAlias);
        self::assertSame($partnerWorkout->id?->toRfc4122(), $reloaded->partnerWorkout?->id?->toRfc4122());
        self::assertNull($this->entityManager->find(WorkoutPartnership::class, $pendingId));
    }

    public function testRevokingAConnectionRemovesThePendingRequestsBetweenBothUsers(): void
    {
        $requester = $this->createUser('rev-requester');
        $partner = $this->createUser('rev-partner');
        $connection = $this->connect($requester, $partner);
        $pendingId = $this->idOf($this->persistPartnership($this->createWorkout($requester), $partner));

        $this->service(ProfileConnectionResponseService::class)->revoke($connection);

        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(WorkoutPartnership::class, $pendingId));
    }

    /**
     * @return array{WorkoutPartnership, Workout, Workout}
     */
    private function createConfirmedPartnership(string $prefix): array
    {
        $partner = $this->createUser($prefix . '-partner');
        $requesterWorkout = $this->createWorkout($this->createUser($prefix . '-requester'));
        $partnerWorkout = $this->createWorkout($partner);
        $partnership = $this->persistPartnership($requesterWorkout, $partner);
        $partnership->partnerWorkout = $partnerWorkout;
        $partnership->status = WorkoutPartnershipStatusEnum::CONFIRMED;
        $this->entityManager->flush();

        return [$partnership, $requesterWorkout, $partnerWorkout];
    }

    private function persistPartnership(Workout $workout, User $partner): WorkoutPartnership
    {
        $partnership = new WorkoutPartnership($workout, $partner, new \DateTimeImmutable());
        $this->entityManager->persist($partnership);
        $this->entityManager->flush();

        return $partnership;
    }

    private function connect(User $requester, User $addressee): ProfileConnection
    {
        $connection = new ProfileConnection();
        $connection->requester = $requester;
        $connection->addressee = $addressee;
        $connection->status = ProfileConnectionStatusEnum::ACCEPTED;
        $this->entityManager->persist($connection);
        $this->entityManager->flush();

        return $connection;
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
            $name . '-lifecycle@test.com',
            'Life' . str_replace('-', '', $name),
            ProfileSharingTestHelper::uniqueShareCode(),
        );
        $this->createdUsers[] = $user;

        return $user;
    }

    private function reload(WorkoutPartnership $partnership): WorkoutPartnership
    {
        $id = $this->idOf($partnership);
        $this->entityManager->clear();

        return $this->entityManager->find(WorkoutPartnership::class, $id)
            ?? throw new \LogicException('The partnership should still exist.');
    }

    /**
     * Rechargé depuis la base, comme en production : ses séances (supprimées en cascade avec lui)
     * ne sont pas dans la collection d'un objet créé pendant le test.
     */
    private function reloadUser(User $user): User
    {
        return $this->entityManager->find(User::class, $user->id) ?? throw new \LogicException('Unknown user.');
    }

    private function idOf(WorkoutPartnership $partnership): Uuid
    {
        return $partnership->id ?? throw new \LogicException('The partnership is not persisted.');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        /** @var T $service */
        $service = static::getContainer()->get($class);

        return $service;
    }
}
