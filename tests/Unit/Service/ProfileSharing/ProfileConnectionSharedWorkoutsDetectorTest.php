<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ProfileSharing;

use App\Entity\ProfileConnection;
use App\Entity\User;
use App\Enum\Entity\ProfileConnection\ProfileConnectionStatusEnum;
use App\Repository\WorkoutStatsRepository;
use App\Security\Voter\ProfileConnectionVoter;
use App\Service\ProfileSharing\ProfileConnectionSharedWorkoutsDetector;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class ProfileConnectionSharedWorkoutsDetectorTest extends TestCase
{
    use CreatesProfileSharingUsersTrait;

    public function testKeepsTheConnectionsWhoseCounterpartSharesAtLeastOneWorkout(): void
    {
        $me = $this->createSearchableUser('Me', 'M3M3M3');
        $active = $this->createConnection($me, $this->createSearchableUser('Active', 'A1C7V3'));
        $empty = $this->createConnection($me, $this->createSearchableUser('Empty', 'E3P7Y9'));

        $detected = $this->createDetector([(string) $active->counterpartOf($me)->id])->findWithSharedWorkouts($me, [$active, $empty]);

        self::assertSame([$active], $detected);
    }

    public function testNeverAsksAboutAConnectionWhoseWorkoutsTheViewerCannotSee(): void
    {
        $me = $this->createSearchableUser('Me', 'M3M3M3');
        $visible = $this->createConnection($me, $this->createSearchableUser('Visible', 'V1S1B3'));
        $hidden = $this->createConnection($me, $this->createSearchableUser('Hidden', 'H1DD3N'));

        $repository = $this->createMock(WorkoutStatsRepository::class);
        $repository->expects(self::once())
            ->method('findOwnerIdsWithAnyWorkout')
            ->with([(string) $visible->counterpartOf($me)->id])
            ->willReturn([(string) $visible->counterpartOf($me)->id]);

        $detected = new ProfileConnectionSharedWorkoutsDetector($repository, $this->createAuthorizationChecker([$visible]))
            ->findWithSharedWorkouts($me, [$visible, $hidden]);

        self::assertSame([$visible], $detected);
    }

    /**
     * @param list<string> $ownerIdsWithWorkout
     */
    private function createDetector(array $ownerIdsWithWorkout): ProfileConnectionSharedWorkoutsDetector
    {
        $repository = $this->createStub(WorkoutStatsRepository::class);
        $repository->method('findOwnerIdsWithAnyWorkout')->willReturnCallback(
            static fn (array $ownerIds): array => array_values(array_intersect($ownerIds, $ownerIdsWithWorkout)),
        );

        return new ProfileConnectionSharedWorkoutsDetector($repository, $this->createAuthorizationChecker(null));
    }

    /**
     * @param list<ProfileConnection>|null $viewable null : toutes
     */
    private function createAuthorizationChecker(?array $viewable): AuthorizationCheckerInterface
    {
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(
            static fn (mixed $attribute, mixed $subject): bool => ProfileConnectionVoter::VIEW_WORKOUTS === $attribute
                && (null === $viewable || \in_array($subject, $viewable, true)),
        );

        return $authorizationChecker;
    }

    private function createConnection(User $me, User $counterpart): ProfileConnection
    {
        $connection = new ProfileConnection();
        $connection->requester = $me;
        $connection->addressee = $counterpart;
        $connection->status = ProfileConnectionStatusEnum::ACCEPTED;

        return $connection;
    }
}
