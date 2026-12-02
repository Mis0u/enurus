<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security\WorkoutPartnership;

use App\Entity\Exercise;
use App\Entity\ProfileConnection;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Repository\ExerciseRepository;
use App\Repository\ProfileConnectionRepository;
use App\Tests\Functional\Helper\WorkoutTestHelper;
use App\Tests\Functional\Security\Trait\FunctionalTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mention « Séance faite avec… ». Le hub des fixtures (`user-fixture-26-workout`) est connecté en
 * ACCEPTED, partage activé des deux côtés, à `user-fixture-connection-{0..9}`, qui ne sont pas
 * connectés entre eux.
 */
final class WorkoutPartnerMentionTest extends WebTestCase
{
    use FunctionalTestTrait;

    private const string HUB = 'user-fixture-26-workout@test.com';

    private const string PARTNER = 'user-fixture-connection-3@test.com';

    private const string OTHER_CONNECTION = 'user-fixture-connection-4@test.com';

    private const string STRANGER = 'user-fixture-0@test.com';

    private const string MENTION = '[data-test="partner-mention"]';

    public function testOwnWorkoutNamesThePartnerWithALinkToTheirDashboard(): void
    {
        $client = $this->login(self::HUB);
        [$hubWorkout] = $this->createConfirmedPartnership();

        $crawler = $client->request(Request::METHOD_GET, $this->showUrl($hubWorkout));

        self::assertSelectorTextContains(self::MENTION, 'Séance faite avec user-connection-3');
        self::assertSame($this->dashboardUrlOf(self::PARTNER), $crawler->filter(self::MENTION . ' a')->attr('href'));
        self::assertCount(1, $crawler->filter(self::MENTION . ' form[action$="/retirer"]'));
    }

    public function testThePartnerNameIsPlainTextWhenTheirDashboardIsClosed(): void
    {
        $client = $this->login(self::HUB);
        [$hubWorkout] = $this->createConfirmedPartnership();
        $this->getUserByEmail(self::PARTNER)->isDiscoverable = false;
        $this->entityManager()->flush();

        $crawler = $client->request(Request::METHOD_GET, $this->showUrl($hubWorkout));

        self::assertSelectorTextContains(self::MENTION, 'user-connection-3');
        self::assertCount(0, $crawler->filter(self::MENTION . ' a'));
    }

    public function testAPendingRequestShowsNoMention(): void
    {
        $client = $this->login(self::HUB);
        [$hubWorkout] = $this->createConfirmedPartnership(WorkoutPartnershipStatusEnum::PENDING);

        $client->request(Request::METHOD_GET, $this->showUrl($hubWorkout));

        self::assertSelectorNotExists(self::MENTION);
    }

    public function testTheWorkoutListTagsTheWorkoutDoneTogether(): void
    {
        $client = $this->login(self::HUB);
        $this->createConfirmedPartnership();

        $client->request(Request::METHOD_GET, '/fr/mes-seances');

        self::assertSelectorTextContains(self::MENTION, 'avec user-connection-3');
    }

    public function testAConnectionWithoutAccessToThePartnerSeesThePlainName(): void
    {
        $client = $this->login(self::OTHER_CONNECTION);
        [$hubWorkout] = $this->createConfirmedPartnership();
        $this->getUserByEmail(self::HUB)->shareWorkouts = true;
        $this->entityManager()->flush();

        $crawler = $client->request(Request::METHOD_GET, \sprintf(
            '/fr/connexions/%s/seances/%s',
            $this->connectionOf(self::HUB, self::OTHER_CONNECTION)->id,
            $hubWorkout->id,
        ));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(self::MENTION, 'user-connection-3');
        self::assertCount(0, $crawler->filter(self::MENTION . ' a'));
        self::assertCount(0, $crawler->filter(self::MENTION . ' form'));
    }

    public function testWithdrawingRemovesTheMentionOnBothSides(): void
    {
        $client = $this->login(self::HUB);
        [$hubWorkout, , $partnership] = $this->createConfirmedPartnership();
        $crawler = $client->request(Request::METHOD_GET, $this->showUrl($hubWorkout));

        $client->request(Request::METHOD_POST, \sprintf('/fr/connexions/seances-a-deux/%s/retirer', $partnership->id), [
            '_token' => $crawler->filter(self::MENTION . ' input[name="_token"]')->attr('value'),
        ]);

        self::assertResponseRedirects($this->showUrl($hubWorkout));
        $this->entityManager()->clear();
        self::assertSame(
            WorkoutPartnershipStatusEnum::WITHDRAWN,
            $this->entityManager()->find(WorkoutPartnership::class, $partnership->id)?->status,
        );
        $client->request(Request::METHOD_GET, $this->showUrl($hubWorkout));
        self::assertSelectorNotExists(self::MENTION);
    }

    public function testAStrangerCannotWithdrawTheMention(): void
    {
        $client = $this->login(self::STRANGER);
        [, , $partnership] = $this->createConfirmedPartnership();

        $client->request(Request::METHOD_POST, \sprintf('/fr/connexions/seances-a-deux/%s/retirer', $partnership->id));

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    /**
     * @return array{Workout, Workout, WorkoutPartnership}
     */
    private function createConfirmedPartnership(
        WorkoutPartnershipStatusEnum $status = WorkoutPartnershipStatusEnum::CONFIRMED,
    ): array {
        $hubWorkout = $this->persistWorkout(self::HUB);
        $partnerWorkout = $this->persistWorkout(self::PARTNER);
        $partnership = new WorkoutPartnership($hubWorkout, $this->getUserByEmail(self::PARTNER), new \DateTimeImmutable());
        $partnership->status = $status;
        $partnership->partnerWorkout = WorkoutPartnershipStatusEnum::PENDING === $status ? null : $partnerWorkout;
        $this->entityManager()->persist($partnership);
        $this->entityManager()->flush();

        return [$hubWorkout, $partnerWorkout, $partnership];
    }

    private function persistWorkout(string $ownerEmail): Workout
    {
        return WorkoutTestHelper::persistPastWorkout(
            $this->entityManager(),
            $this->getUserByEmail($ownerEmail),
            $this->publicExercise(),
            'now',
            [[60.0, 10]],
        );
    }

    private function dashboardUrlOf(string $connectionEmail): string
    {
        return \sprintf('/fr/connexions/%s/tableau-de-bord', $this->connectionOf(self::HUB, $connectionEmail)->id);
    }

    private function connectionOf(string $firstEmail, string $secondEmail): ProfileConnection
    {
        /** @var ProfileConnectionRepository $repository */
        $repository = static::getContainer()->get(ProfileConnectionRepository::class);

        return $repository->findBetween($this->getUserByEmail($firstEmail), $this->getUserByEmail($secondEmail))
            ?? throw new \LogicException('The fixture users are not connected.');
    }

    private function showUrl(Workout $workout): string
    {
        return \sprintf('/fr/seance/%s', $workout->id);
    }

    private function publicExercise(): Exercise
    {
        /** @var ExerciseRepository $repository */
        $repository = static::getContainer()->get(ExerciseRepository::class);

        return $repository->find(WorkoutTestHelper::getPublicExerciseId($repository))
            ?? throw new \LogicException('No public exercise.');
    }

    private function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        return $entityManager;
    }
}
