<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security\WorkoutPartnership;

use App\Entity\Exercise;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Repository\ExerciseRepository;
use App\Tests\Functional\Helper\WorkoutTestHelper;
use App\Tests\Functional\Security\Trait\FunctionalTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

/**
 * Réponse du partenaire à une séance à deux, depuis la page Connexions. Le hub des fixtures
 * (`user-fixture-26-workout`) est connecté en ACCEPTED à `user-fixture-connection-5`.
 */
final class WorkoutPartnershipResponseTest extends WebTestCase
{
    use FunctionalTestTrait;

    private const string PARTNER = 'user-fixture-26-workout@test.com';

    private const string REQUESTER = 'user-fixture-connection-5@test.com';

    private const string STRANGER = 'user-fixture-0@test.com';

    private const string LIST_URL = '/fr/connexions';

    /**
     * Assez ancien pour qu'aucune séance fixture du partenaire ne tombe ce jour-là.
     */
    private const string REQUESTER_WORKOUT_DATE = '-400 days 07:00';

    public function testTheRequestIsListedOnTheConnectionsPage(): void
    {
        $client = $this->login(self::PARTNER);
        $this->createPendingRequest();

        $crawler = $client->request(Request::METHOD_GET, self::LIST_URL);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('user-connection-5', $crawler->filter('[data-test="partnership-request"]')->text());
    }

    public function testLinkingAWorkoutOfTheSameDayConfirmsThePartnership(): void
    {
        $client = $this->login(self::PARTNER);
        $partnership = $this->createPendingRequest();
        $partnerWorkout = $this->persistWorkout(self::PARTNER, '-400 days 18:30');
        $crawler = $client->request(Request::METHOD_GET, self::LIST_URL);

        $client->request(Request::METHOD_POST, $this->actionUrl($partnership, 'relier'), [
            '_token' => $this->tokenOf($crawler, 'relier'),
            'workoutId' => (string) $partnerWorkout->id,
        ]);

        self::assertResponseRedirects(self::LIST_URL);
        $reloaded = $this->reload($partnership);
        self::assertSame(WorkoutPartnershipStatusEnum::CONFIRMED, $reloaded->status);
        self::assertSame((string) $partnerWorkout->id, (string) $reloaded->partnerWorkout?->id);
    }

    public function testOnlyWorkoutsOfTheSameDayAreOffered(): void
    {
        $client = $this->login(self::PARTNER);
        $this->createPendingRequest();
        $this->persistWorkout(self::PARTNER, '-401 days 18:30');

        $crawler = $client->request(Request::METHOD_GET, self::LIST_URL);

        self::assertCount(0, $crawler->filter('select[name="workoutId"] option'));
        self::assertNotNull($crawler->filter('select[name="workoutId"]')->attr('disabled'));
    }

    public function testLinkingAWorkoutOfAnotherDayIsRefused(): void
    {
        $client = $this->login(self::PARTNER);
        $partnership = $this->createPendingRequest();
        $otherDayWorkout = $this->persistWorkout(self::PARTNER, '-401 days 18:30');
        $crawler = $client->request(Request::METHOD_GET, self::LIST_URL);

        $client->request(Request::METHOD_POST, $this->actionUrl($partnership, 'relier'), [
            '_token' => $this->tokenOf($crawler, 'relier'),
            'workoutId' => (string) $otherDayWorkout->id,
        ]);

        self::assertSame(WorkoutPartnershipStatusEnum::PENDING, $this->reload($partnership)->status);
    }

    public function testDecliningMarksThePartnershipDeclined(): void
    {
        $client = $this->login(self::PARTNER);
        $partnership = $this->createPendingRequest();
        $crawler = $client->request(Request::METHOD_GET, self::LIST_URL);

        $client->request(Request::METHOD_POST, $this->actionUrl($partnership, 'refuser'), [
            '_token' => $this->tokenOf($crawler, 'refuser'),
        ]);

        self::assertResponseRedirects(self::LIST_URL);
        self::assertSame(WorkoutPartnershipStatusEnum::DECLINED, $this->reload($partnership)->status);
    }

    public function testTheRequesterCannotAnswerTheirOwnRequest(): void
    {
        $client = $this->login(self::REQUESTER);
        $partnership = $this->createPendingRequest();

        $client->request(Request::METHOD_POST, $this->actionUrl($partnership, 'refuser'));

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testAStrangerCannotAnswerTheRequest(): void
    {
        $client = $this->login(self::STRANGER);
        $partnership = $this->createPendingRequest();

        $client->request(Request::METHOD_POST, $this->actionUrl($partnership, 'reprendre'));

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testTakingOverReturnsADraftAtTheDateOfTheRequesterWorkout(): void
    {
        $client = $this->login(self::PARTNER);
        $partnership = $this->createPendingRequest();

        $data = $this->takeOver($client, $partnership);

        self::assertNotEmpty($data['draft']);
        self::assertSame($this->requesterWorkoutOf($partnership)->performedAt->format('Y-m-d'), $data['date']);
        self::assertSame((string) $partnership->id, $data['partnershipId']);
        self::assertSame('/fr/enregistre-seance', $data['redirectUrl']);
    }

    public function testSavingTheTakenOverWorkoutLinksItAtTheRequesterDate(): void
    {
        $client = $this->login(self::PARTNER);
        $partnership = $this->createPendingRequest();

        $this->submitWorkout($client, [
            'workout' => [
                'partnership' => (string) $partnership->id,
            ],
        ]);

        $reloaded = $this->reload($partnership);
        self::assertSame(WorkoutPartnershipStatusEnum::CONFIRMED, $reloaded->status);
        self::assertSame(
            $this->requesterWorkoutOf($reloaded)->performedAt->format('Y-m-d'),
            $reloaded->partnerWorkout?->performedAt->format('Y-m-d'),
        );
    }

    public function testAWorkoutTakenOverFromAnAnsweredRequestIsSavedWithoutMention(): void
    {
        $client = $this->login(self::PARTNER);
        $partnership = $this->createPendingRequest(WorkoutPartnershipStatusEnum::DECLINED);

        $this->submitWorkout($client, [
            'workout' => [
                'partnership' => (string) $partnership->id,
            ],
        ]);

        self::assertResponseRedirects('/fr/tableau-de-bord');
        self::assertNull($this->reload($partnership)->partnerWorkout);
    }

    public function testTheEmailLinkOfARequestNoLongerPendingSaysSo(): void
    {
        $client = $this->login(self::PARTNER);

        $client->request(Request::METHOD_GET, self::LIST_URL . '?seance-a-deux=' . Uuid::v7());

        self::assertSelectorExists('[data-test="partnership-unavailable"]');
    }

    public function testTheEmailLinkOfAPendingRequestShowsIt(): void
    {
        $client = $this->login(self::PARTNER);
        $partnership = $this->createPendingRequest();

        $client->request(Request::METHOD_GET, self::LIST_URL . '?seance-a-deux=' . $partnership->id);

        self::assertSelectorNotExists('[data-test="partnership-unavailable"]');
        self::assertSelectorExists('#seances-a-confirmer');
    }

    /**
     * @return array<string, mixed>
     */
    private function takeOver(KernelBrowser $client, WorkoutPartnership $partnership): array
    {
        $crawler = $client->request(Request::METHOD_GET, self::LIST_URL);
        $token = $crawler->filter('[data-test="partnership-request"]')->attr('data-profile-connection--workout-copy-csrf-token-value');

        $client->request(Request::METHOD_POST, $this->actionUrl($partnership, 'reprendre'), server: [
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            'HTTP_X_CSRF_TOKEN' => $token,
        ]);
        self::assertResponseIsSuccessful();

        /** @var array<string, mixed> $data */
        $data = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $data;
    }

    private function createPendingRequest(WorkoutPartnershipStatusEnum $status = WorkoutPartnershipStatusEnum::PENDING): WorkoutPartnership
    {
        $partnership = new WorkoutPartnership(
            $this->persistWorkout(self::REQUESTER, self::REQUESTER_WORKOUT_DATE),
            $this->getUserByEmail(self::PARTNER),
            new \DateTimeImmutable(),
        );
        $partnership->status = $status;
        $this->entityManager()->persist($partnership);
        $this->entityManager()->flush();

        return $partnership;
    }

    private function persistWorkout(string $ownerEmail, string $performedAt): Workout
    {
        return WorkoutTestHelper::persistPastWorkout(
            $this->entityManager(),
            $this->getUserByEmail($ownerEmail),
            $this->publicExercise(),
            $performedAt,
            [[60.0, 10], [70.0, 8]],
        );
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function submitWorkout(KernelBrowser $client, array $overrides): void
    {
        WorkoutTestHelper::submitWorkout($client, $this->exerciseRepository(), $overrides);
    }

    private function tokenOf(Crawler $crawler, string $action): string
    {
        return $crawler->filter(\sprintf('form[action$="/%s"] input[name="_token"]', $action))->attr('value')
            ?? throw new \LogicException('No CSRF token.');
    }

    private function actionUrl(WorkoutPartnership $partnership, string $action): string
    {
        return \sprintf('/fr/connexions/seances-a-deux/%s/%s', $partnership->id, $action);
    }

    private function reload(WorkoutPartnership $partnership): WorkoutPartnership
    {
        $this->entityManager()->clear();

        return $this->entityManager()->find(WorkoutPartnership::class, $partnership->id)
            ?? throw new \LogicException('The partnership should exist.');
    }

    private function requesterWorkoutOf(WorkoutPartnership $partnership): Workout
    {
        return $partnership->requesterWorkout ?? throw new \LogicException('No requester workout.');
    }

    private function publicExercise(): Exercise
    {
        return $this->exerciseRepository()->find(WorkoutTestHelper::getPublicExerciseId($this->exerciseRepository()))
            ?? throw new \LogicException('No public exercise.');
    }

    private function exerciseRepository(): ExerciseRepository
    {
        /** @var ExerciseRepository $repository */
        $repository = static::getContainer()->get(ExerciseRepository::class);

        return $repository;
    }

    private function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        return $entityManager;
    }
}
