<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\WorkoutPartnership;

use App\Entity\ProfileConnection;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Repository\ProfileConnectionRepository;
use App\Repository\WorkoutPartnershipRepository;
use App\Service\WorkoutPartnership\WorkoutPartnerMentionBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Uid\Uuid;

final class WorkoutPartnerMentionBuilderTest extends TestCase
{
    use CreatesWorkoutPartnershipsTrait;

    private const string DASHBOARD_URL = '/fr/connexions/42/tableau-de-bord';

    public function testNamesThePartnerWithALinkWhenTheirDashboardIsOpenToTheViewer(): void
    {
        $partnership = $this->createConfirmedPartnership();
        $workout = $this->requesterWorkoutOf($partnership);

        $mention = $this->createBuilder($partnership, canViewDashboard: true)->forWorkout($workout, $this->requesterOf($partnership));

        self::assertNotNull($mention);
        self::assertSame((string) $partnership->id, $mention->partnershipId);
        self::assertSame('Lina', $mention->alias);
        self::assertSame(self::DASHBOARD_URL, $mention->dashboardUrl);
    }

    public function testNamesThePartnerWithoutLinkWhenTheirDashboardIsClosedToTheViewer(): void
    {
        $partnership = $this->createConfirmedPartnership();
        $workout = $this->requesterWorkoutOf($partnership);

        $mention = $this->createBuilder($partnership, canViewDashboard: false)->forWorkout($workout, $this->createUser('Hugo'));

        self::assertNotNull($mention);
        self::assertSame('Lina', $mention->alias);
        self::assertNull($mention->dashboardUrl);
    }

    public function testNeverLinksThePartnerToThemself(): void
    {
        $partnership = $this->createConfirmedPartnership();
        $workout = $this->requesterWorkoutOf($partnership);

        $mention = $this->createBuilder($partnership, canViewDashboard: true)->forWorkout($workout, $this->partnerOf($partnership));

        self::assertNotNull($mention);
        self::assertNull($mention->dashboardUrl);
    }

    public function testKeepsTheLastKnownAliasOfADeletedAccountWithoutLink(): void
    {
        $partnership = $this->createConfirmedPartnership();
        $workout = $this->requesterWorkoutOf($partnership);
        $partnership->detachUser($this->partnerOf($partnership));

        $mention = $this->createBuilder($partnership, canViewDashboard: true)->forWorkout($workout, $this->requesterOf($partnership));

        self::assertNotNull($mention);
        self::assertSame('Lina', $mention->alias);
        self::assertNull($mention->dashboardUrl);
    }

    public function testGivesNoMentionToAWorkoutOutsideThePartnership(): void
    {
        $partnership = $this->createConfirmedPartnership();
        $otherWorkout = $this->createWorkout($this->requesterOf($partnership));

        self::assertSame([], $this->createBuilder($partnership, canViewDashboard: true)->forWorkouts([$otherWorkout], $this->requesterOf($partnership)));
    }

    private function createConfirmedPartnership(): WorkoutPartnership
    {
        $partnership = $this->createPartnership(WorkoutPartnershipStatusEnum::CONFIRMED);
        $partnership->id = Uuid::v7();
        $partnership->partnerWorkout = $this->createWorkout($this->partnerOf($partnership));

        return $partnership;
    }

    private function createBuilder(WorkoutPartnership $partnership, bool $canViewDashboard): WorkoutPartnerMentionBuilder
    {
        $partnershipRepository = $this->createStub(WorkoutPartnershipRepository::class);
        $partnershipRepository->method('findConfirmedInvolvingWorkouts')->willReturn([$partnership]);

        $connectionRepository = $this->createStub(ProfileConnectionRepository::class);
        $connectionRepository->method('findBetween')->willReturn(new ProfileConnection());

        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn($canViewDashboard);

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn(self::DASHBOARD_URL);

        return new WorkoutPartnerMentionBuilder($partnershipRepository, $connectionRepository, $authorizationChecker, $urlGenerator);
    }
}
