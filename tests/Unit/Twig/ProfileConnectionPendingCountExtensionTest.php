<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Entity\User;
use App\Repository\ProfileConnectionRepository;
use App\Repository\WorkoutPartnershipRepository;
use App\Twig\Extension\ProfileConnectionPendingCountExtension;
use PHPUnit\Framework\TestCase;

final class ProfileConnectionPendingCountExtensionTest extends TestCase
{
    public function testCountsTheConnectionRequestsAndTheWorkoutsTogetherAwaitingTheUsersAnswer(): void
    {
        $user = new User();

        $connectionRepository = $this->createMock(ProfileConnectionRepository::class);
        $connectionRepository->expects(self::once())->method('countPendingReceivedBy')->with($user)->willReturn(3);
        $partnershipRepository = $this->createMock(WorkoutPartnershipRepository::class);
        $partnershipRepository->expects(self::once())->method('countPendingForPartner')->with($user)->willReturn(2);

        self::assertSame(5, new ProfileConnectionPendingCountExtension($connectionRepository, $partnershipRepository)->pendingCount($user));
    }
}
