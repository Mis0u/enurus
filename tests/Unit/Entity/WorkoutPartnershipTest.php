<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Tests\Unit\Service\WorkoutPartnership\CreatesWorkoutPartnershipsTrait;
use PHPUnit\Framework\TestCase;

final class WorkoutPartnershipTest extends TestCase
{
    use CreatesWorkoutPartnershipsTrait;

    public function testANewPartnershipIsPendingBetweenTheWorkoutOwnerAndThePartner(): void
    {
        $partnership = $this->createPartnership();

        self::assertSame(WorkoutPartnershipStatusEnum::PENDING, $partnership->status);
        self::assertSame($partnership->requesterWorkout?->owner, $partnership->requester);
        self::assertNull($partnership->partnerWorkout);
        self::assertNull($partnership->respondedAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-02 19:00:00'), $partnership->requestedAt);
    }

    public function testANewPartnershipRemembersTheAliasOfBothParties(): void
    {
        $partnership = $this->createPartnership();

        self::assertSame('Max', $partnership->requesterAlias);
        self::assertSame('Lina', $partnership->partnerAlias);
    }

    public function testInvolvesBothPartiesOnly(): void
    {
        $partnership = $this->createPartnership();

        self::assertTrue($partnership->involves($this->requesterOf($partnership)));
        self::assertTrue($partnership->involves($this->partnerOf($partnership)));
        self::assertFalse($partnership->involves($this->createUser('Hugo')));
    }

    public function testTheCounterpartOfAWorkoutIsThePartyOnTheOtherSide(): void
    {
        $partnership = $this->createPartnership();
        $partnerWorkout = $this->createWorkout($this->partnerOf($partnership));
        $partnership->partnerWorkout = $partnerWorkout;

        self::assertSame($partnership->partner, $partnership->counterpartOf($this->requesterWorkoutOf($partnership)));
        self::assertSame($partnership->requester, $partnership->counterpartOf($partnerWorkout));
    }

    public function testTheCounterpartAliasFollowsTheCurrentNickname(): void
    {
        $partnership = $this->createPartnership();
        $partnerWorkout = $this->createWorkout($this->partnerOf($partnership));
        $partnership->partnerWorkout = $partnerWorkout;
        $this->partnerOf($partnership)->nickname = 'LinaFit';

        self::assertSame('LinaFit', $partnership->counterpartAliasOf($this->requesterWorkoutOf($partnership)));
        self::assertSame('Max', $partnership->counterpartAliasOf($partnerWorkout));
    }

    public function testTheCounterpartAliasFallsBackToTheLastKnownOneOnceTheAccountIsGone(): void
    {
        $partnership = $this->createPartnership(WorkoutPartnershipStatusEnum::CONFIRMED);
        $workout = $this->requesterWorkoutOf($partnership);
        $partnership->detachUser($this->partnerOf($partnership));

        self::assertSame('Lina', $partnership->counterpartAliasOf($workout));
    }

    public function testRefreshingAliasesFollowsTheCurrentNicknames(): void
    {
        $partnership = $this->createPartnership();
        $this->requesterOf($partnership)->nickname = 'MaxPower';
        $this->partnerOf($partnership)->nickname = 'LinaFit';

        $partnership->refreshAliases();

        self::assertSame('MaxPower', $partnership->requesterAlias);
        self::assertSame('LinaFit', $partnership->partnerAlias);
    }

    public function testDetachingAWorkoutReleasesOnlyItsSide(): void
    {
        $partnership = $this->createPartnership(WorkoutPartnershipStatusEnum::CONFIRMED);
        $partnerWorkout = $this->createWorkout($this->partnerOf($partnership));
        $partnership->partnerWorkout = $partnerWorkout;

        $partnership->detachWorkout($this->requesterWorkoutOf($partnership));

        self::assertNull($partnership->requesterWorkout);
        self::assertSame($partnerWorkout, $partnership->partnerWorkout);
        self::assertFalse($partnership->hasNoWorkoutLeft());
    }

    public function testHasNoWorkoutLeftOnceBothSidesAreDetached(): void
    {
        $partnership = $this->createPartnership();

        $partnership->detachWorkout($this->requesterWorkoutOf($partnership));

        self::assertTrue($partnership->hasNoWorkoutLeft());
    }

    public function testDetachingAUserFreezesTheirLatestAliasAndReleasesTheirSide(): void
    {
        $partnership = $this->createPartnership(WorkoutPartnershipStatusEnum::CONFIRMED);
        $partnerWorkout = $this->createWorkout($this->partnerOf($partnership));
        $partnership->partnerWorkout = $partnerWorkout;
        $requester = $this->requesterOf($partnership);
        $requester->nickname = 'MaxPower';

        $partnership->detachUser($requester);

        self::assertNull($partnership->requester);
        self::assertNull($partnership->requesterWorkout);
        self::assertSame('MaxPower', $partnership->requesterAlias);
        self::assertSame($partnerWorkout, $partnership->partnerWorkout);
    }
}
