<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\WorkoutPartnership;

use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Exception\WorkoutPartnership\WorkoutPartnershipException;
use App\Exception\WorkoutPartnership\WorkoutPartnershipFailureReasonEnum;
use Symfony\Component\Uid\Uuid;

trait CreatesWorkoutPartnershipsTrait
{
    private function createUser(string $nickname): User
    {
        $user = new User();
        $user->id = Uuid::v7();
        $user->email = strtolower($nickname) . '@test.com';
        $user->nickname = $nickname;

        return $user;
    }

    private function createWorkout(User $owner, string $performedAt = '2026-12-02 18:00:00'): Workout
    {
        $workout = new Workout();
        $workout->id = Uuid::v7();
        $workout->owner = $owner;
        $workout->performedAt = new \DateTimeImmutable($performedAt);

        return $workout;
    }

    private function createPartnership(
        WorkoutPartnershipStatusEnum $status = WorkoutPartnershipStatusEnum::PENDING,
        ?Workout $partnerWorkout = null,
    ): WorkoutPartnership {
        $partnership = new WorkoutPartnership(
            $this->createWorkout($this->createUser('Max')),
            $this->createUser('Lina'),
            new \DateTimeImmutable('2026-12-02 19:00:00'),
        );
        $partnership->status = $status;
        $partnership->partnerWorkout = $partnerWorkout;

        return $partnership;
    }

    private function partnerOf(WorkoutPartnership $partnership): User
    {
        return $partnership->partner ?? throw new \LogicException('The partnership has no partner.');
    }

    private function requesterWorkoutOf(WorkoutPartnership $partnership): Workout
    {
        return $partnership->requesterWorkout ?? throw new \LogicException('The partnership has no requester workout.');
    }

    private function requesterOf(WorkoutPartnership $partnership): User
    {
        return $partnership->requester ?? throw new \LogicException('The partnership has no requester.');
    }

    private function assertFailsWith(WorkoutPartnershipFailureReasonEnum $reason, callable $action): void
    {
        try {
            $action();
        } catch (WorkoutPartnershipException $exception) {
            self::assertSame($reason, $exception->reason);

            return;
        }

        self::fail(\sprintf('Expected the "%s" failure.', $reason->value));
    }
}
