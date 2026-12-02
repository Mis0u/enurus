<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\WorkoutPartnership;

use App\Entity\ProfileConnection;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\ProfileConnection\ProfileConnectionStatusEnum;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Exception\WorkoutPartnership\WorkoutPartnershipFailureReasonEnum;
use App\Repository\ProfileConnectionRepository;
use App\Repository\WorkoutPartnershipRepository;
use App\Service\WorkoutPartnership\WorkoutPartnershipRequestNotifier;
use App\Service\WorkoutPartnership\WorkoutPartnershipRequestService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class WorkoutPartnershipRequestServiceTest extends TestCase
{
    use CreatesWorkoutPartnershipsTrait;

    private const string NOW = '2026-12-02 19:00:00';

    public function testCreatesAPendingRequestFromTheWorkoutOwnerToTheirConnection(): void
    {
        [$workout, $partner] = $this->createConnectedWorkoutAndPartner();
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('persist')->with(self::isInstanceOf(WorkoutPartnership::class));
        $entityManager->expects(self::once())->method('flush');

        $partnership = $this->createService(entityManager: $entityManager)->request($workout, $partner);

        self::assertSame($workout, $partnership->requesterWorkout);
        self::assertSame($workout->owner, $partnership->requester);
        self::assertSame($partner, $partnership->partner);
        self::assertSame(WorkoutPartnershipStatusEnum::PENDING, $partnership->status);
        self::assertEquals(new \DateTimeImmutable(self::NOW), $partnership->requestedAt);
    }

    public function testNotifiesThePartner(): void
    {
        [$workout, $partner] = $this->createConnectedWorkoutAndPartner();
        $notifier = $this->createMock(WorkoutPartnershipRequestNotifier::class);
        $notifier->expects(self::once())->method('notify')->with(self::isInstanceOf(WorkoutPartnership::class));

        $this->createService(notifier: $notifier)->request($workout, $partner);
    }

    public function testRejectsChoosingOneselfAsPartner(): void
    {
        $owner = $this->createUser('Max');

        $this->assertRequestFailsWith(
            WorkoutPartnershipFailureReasonEnum::SELF_REQUEST,
            $this->createService(),
            $this->createWorkout($owner),
            $owner,
        );
    }

    /**
     * @return iterable<string, array{?ProfileConnectionStatusEnum}>
     */
    public static function notConnectedStatuses(): iterable
    {
        yield 'no connection' => [null];
        yield 'pending' => [ProfileConnectionStatusEnum::PENDING];
        yield 'declined' => [ProfileConnectionStatusEnum::DECLINED];
        yield 'revoked' => [ProfileConnectionStatusEnum::REVOKED];
    }

    #[DataProvider('notConnectedStatuses')]
    public function testRejectsAPartnerWhoIsNotAnAcceptedConnection(?ProfileConnectionStatusEnum $status): void
    {
        $this->assertRequestFailsWith(
            WorkoutPartnershipFailureReasonEnum::NOT_CONNECTED,
            $this->createService(connectionStatus: $status),
            $this->createWorkout($this->createUser('Max')),
            $this->createUser('Lina'),
        );
    }

    public function testRejectsAWorkoutAlreadyInvolvedInAPartnership(): void
    {
        [$workout, $partner] = $this->createConnectedWorkoutAndPartner();

        $this->assertRequestFailsWith(
            WorkoutPartnershipFailureReasonEnum::WORKOUT_ALREADY_LINKED,
            $this->createService(existing: $this->createPartnership(WorkoutPartnershipStatusEnum::DECLINED)),
            $workout,
            $partner,
        );
    }

    public function testReplacingWithNoPartnerOnAFreeWorkoutDoesNothing(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');
        $entityManager->expects(self::never())->method('flush');

        $this->createService(entityManager: $entityManager)->replace($this->createWorkout($this->createUser('Max')), null);
    }

    public function testReplacingOnAFreeWorkoutSendsANewRequest(): void
    {
        [$workout, $partner] = $this->createConnectedWorkoutAndPartner();
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('persist')->with(self::isInstanceOf(WorkoutPartnership::class));

        $this->createService(entityManager: $entityManager)->replace($workout, $partner);
    }

    /**
     * @return iterable<string, array{WorkoutPartnershipStatusEnum}>
     */
    public static function allStatuses(): iterable
    {
        foreach (WorkoutPartnershipStatusEnum::cases() as $status) {
            yield $status->value => [$status];
        }
    }

    #[DataProvider('allStatuses')]
    public function testReplacingWithTheCurrentPartnerChangesNothing(WorkoutPartnershipStatusEnum $status): void
    {
        $existing = $this->createPartnership($status);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('remove');
        $entityManager->expects(self::never())->method('persist');

        $this->createService(entityManager: $entityManager, existing: $existing)
            ->replace($this->requesterWorkoutOf($existing), $this->partnerOf($existing));

        self::assertSame($status, $existing->status);
    }

    public function testReplacingAPendingPartnerCancelsTheRequestAndSendsANewOne(): void
    {
        $existing = $this->createPartnership();
        $workout = $this->requesterWorkoutOf($existing);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('remove')->with($existing);
        $entityManager->expects(self::once())->method('persist')->with(self::isInstanceOf(WorkoutPartnership::class));

        $this->createService(entityManager: $entityManager, existing: $existing, existingOnlyOnce: true)
            ->replace($workout, $this->createUser('Hugo'));
    }

    public function testRemovingAPendingPartnerOnlyCancelsTheRequest(): void
    {
        $existing = $this->createPartnership();
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('remove')->with($existing);
        $entityManager->expects(self::once())->method('flush');
        $entityManager->expects(self::never())->method('persist');

        $this->createService(entityManager: $entityManager, existing: $existing)
            ->replace($this->requesterWorkoutOf($existing), null);
    }

    /**
     * @return iterable<string, array{WorkoutPartnershipStatusEnum}>
     */
    public static function answeredStatuses(): iterable
    {
        yield 'confirmed' => [WorkoutPartnershipStatusEnum::CONFIRMED];
        yield 'declined' => [WorkoutPartnershipStatusEnum::DECLINED];
        yield 'withdrawn' => [WorkoutPartnershipStatusEnum::WITHDRAWN];
    }

    #[DataProvider('answeredStatuses')]
    public function testRejectsChangingThePartnerOnceTheRequestWasAnswered(WorkoutPartnershipStatusEnum $status): void
    {
        $existing = $this->createPartnership($status);

        $service = $this->createService(existing: $existing);
        $workout = $this->requesterWorkoutOf($existing);

        $this->assertFailsWith(
            WorkoutPartnershipFailureReasonEnum::PARTNERSHIP_LOCKED,
            static fn () => $service->replace($workout, null),
        );
    }

    public function testRejectsChangingThePartnerFromThePartnerWorkout(): void
    {
        $existing = $this->createPartnership(WorkoutPartnershipStatusEnum::CONFIRMED);
        $partnerWorkout = $this->createWorkout($this->partnerOf($existing));
        $existing->partnerWorkout = $partnerWorkout;

        $service = $this->createService(existing: $existing);
        $hugo = $this->createUser('Hugo');

        $this->assertFailsWith(
            WorkoutPartnershipFailureReasonEnum::PARTNERSHIP_LOCKED,
            static fn () => $service->replace($partnerWorkout, $hugo),
        );
    }

    /**
     * @return array{Workout, User}
     */
    private function createConnectedWorkoutAndPartner(): array
    {
        return [$this->createWorkout($this->createUser('Max')), $this->createUser('Lina')];
    }

    private function createConnection(ProfileConnectionStatusEnum $status): ProfileConnection
    {
        $connection = new ProfileConnection();
        $connection->status = $status;

        return $connection;
    }

    private function assertRequestFailsWith(
        WorkoutPartnershipFailureReasonEnum $reason,
        WorkoutPartnershipRequestService $service,
        Workout $workout,
        User $partner,
    ): void {
        $this->assertFailsWith($reason, static fn (): WorkoutPartnership => $service->request($workout, $partner));
    }

    /**
     * `$existingOnlyOnce` : après l'annulation d'une demande en attente, la séance redevient libre
     * pour la nouvelle demande. `$connectionStatus` null : aucune connexion entre les deux.
     */
    private function createService(
        ?EntityManagerInterface $entityManager = null,
        ?WorkoutPartnership $existing = null,
        bool $existingOnlyOnce = false,
        ?ProfileConnectionStatusEnum $connectionStatus = ProfileConnectionStatusEnum::ACCEPTED,
        ?WorkoutPartnershipRequestNotifier $notifier = null,
    ): WorkoutPartnershipRequestService {
        $lookups = 0;
        $partnershipRepository = $this->createStub(WorkoutPartnershipRepository::class);
        $partnershipRepository->method('findInvolvingWorkout')->willReturnCallback(
            static function () use ($existing, $existingOnlyOnce, &$lookups): ?WorkoutPartnership {
                ++$lookups;

                return $existingOnlyOnce && 1 < $lookups ? null : $existing;
            },
        );

        $connectionRepository = $this->createStub(ProfileConnectionRepository::class);
        $connectionRepository->method('findBetween')->willReturn(
            null === $connectionStatus ? null : $this->createConnection($connectionStatus),
        );

        return new WorkoutPartnershipRequestService(
            $partnershipRepository,
            $connectionRepository,
            $entityManager ?? $this->createStub(EntityManagerInterface::class),
            new MockClock(self::NOW),
            $notifier ?? $this->createStub(WorkoutPartnershipRequestNotifier::class),
        );
    }
}
