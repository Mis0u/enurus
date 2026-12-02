<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\WorkoutPartnership;

use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Repository\WorkoutPartnershipRepository;
use App\Service\WorkoutPartnership\WorkoutPartnershipEditStateResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WorkoutPartnershipEditStateResolverTest extends TestCase
{
    use CreatesWorkoutPartnershipsTrait;

    public function testAWorkoutWithoutPartnerKeepsAnEditableFieldAndAFreeDate(): void
    {
        $state = $this->createResolver(null)->resolve($this->createWorkout($this->createUser('Max')));

        self::assertTrue($state->partnerEditable);
        self::assertFalse($state->dateLocked);
        self::assertNull($state->currentPartner);
        self::assertNull($state->status);
        self::assertNull($state->counterpartAlias);
    }

    public function testAPendingRequestStaysEditableByTheRequesterButLocksTheDate(): void
    {
        $partnership = $this->createPartnership();

        $state = $this->createResolver($partnership)->resolve($this->requesterWorkoutOf($partnership));

        self::assertTrue($state->partnerEditable);
        self::assertTrue($state->dateLocked);
        self::assertSame($partnership->partner, $state->currentPartner);
        self::assertSame(WorkoutPartnershipStatusEnum::PENDING, $state->status);
        self::assertSame('Lina', $state->counterpartAlias);
    }

    /**
     * @return iterable<string, array{WorkoutPartnershipStatusEnum, bool}>
     */
    public static function answeredStatuses(): iterable
    {
        yield 'confirmed' => [WorkoutPartnershipStatusEnum::CONFIRMED, true];
        yield 'declined' => [WorkoutPartnershipStatusEnum::DECLINED, false];
        yield 'withdrawn' => [WorkoutPartnershipStatusEnum::WITHDRAWN, false];
    }

    #[DataProvider('answeredStatuses')]
    public function testAnAnsweredRequestIsReadOnly(WorkoutPartnershipStatusEnum $status, bool $dateLocked): void
    {
        $partnership = $this->createPartnership($status);

        $state = $this->createResolver($partnership)->resolve($this->requesterWorkoutOf($partnership));

        self::assertFalse($state->partnerEditable);
        self::assertSame($dateLocked, $state->dateLocked);
        self::assertNull($state->currentPartner);
        self::assertSame($status, $state->status);
        self::assertSame('Lina', $state->counterpartAlias);
    }

    public function testThePartnerWorkoutIsReadOnlyAndShowsTheRequester(): void
    {
        $partnership = $this->createPartnership(WorkoutPartnershipStatusEnum::CONFIRMED);
        $partnerWorkout = $this->createWorkout($this->partnerOf($partnership));
        $partnership->partnerWorkout = $partnerWorkout;

        $state = $this->createResolver($partnership)->resolve($partnerWorkout);

        self::assertFalse($state->partnerEditable);
        self::assertTrue($state->dateLocked);
        self::assertSame('Max', $state->counterpartAlias);
    }

    private function createResolver(?WorkoutPartnership $partnership): WorkoutPartnershipEditStateResolver
    {
        $repository = $this->createStub(WorkoutPartnershipRepository::class);
        $repository->method('findInvolvingWorkout')->willReturn($partnership);

        return new WorkoutPartnershipEditStateResolver($repository);
    }
}
