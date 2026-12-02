<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security\Workout;

use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Repository\ExerciseRepository;
use App\Repository\WorkoutPartnershipRepository;
use App\Repository\WorkoutRepository;
use App\Tests\Functional\Helper\WorkoutTestHelper;
use App\Tests\Functional\Security\Trait\FunctionalTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

/**
 * Champ « Faite avec » de la séance. Le hub des fixtures (`user-fixture-26-workout`) est connecté
 * en ACCEPTED aux comptes `user-fixture-connection-{0..9}`.
 */
final class WorkoutPartnerFieldTest extends WebTestCase
{
    use FunctionalTestTrait;

    private const string HUB = 'user-fixture-26-workout@test.com';

    private const string USER_WITHOUT_CONNECTION = 'user-fixture-0@test.com';

    private const string PARTNER = 'user-fixture-connection-3@test.com';

    private const string OTHER_PARTNER = 'user-fixture-connection-4@test.com';

    private const string PARTNER_SELECT = 'select[name="workout[partner]"]';

    private const string CREATE_URL = '/fr/enregistre-seance';

    public function testTheCreationFormOffersEveryAcceptedConnection(): void
    {
        $client = $this->login(self::HUB);

        $crawler = $client->request(Request::METHOD_GET, self::CREATE_URL);

        $options = $crawler->filter(self::PARTNER_SELECT . ' option')->each(static fn (Crawler $option): string => $option->text());
        self::assertContains('user-connection-3', $options);
        self::assertContains('user-connection-9', $options);
        self::assertSame('', $crawler->filter(self::PARTNER_SELECT . ' option')->first()->attr('value'));
    }

    public function testTheFieldIsAbsentWithoutAnyConnection(): void
    {
        $client = $this->login(self::USER_WITHOUT_CONNECTION);

        $crawler = $client->request(Request::METHOD_GET, self::CREATE_URL);

        self::assertCount(0, $crawler->filter(self::PARTNER_SELECT));
    }

    public function testSavingAWorkoutWithAPartnerSendsAPendingRequest(): void
    {
        $client = $this->login(self::HUB);

        $this->submitWorkout($client, [
            'workout' => [
                'partner' => $this->userId(self::PARTNER),
            ],
        ]);

        self::assertResponseRedirects('/fr/tableau-de-bord');
        $partnership = $this->partnershipOf($this->latestWorkoutOf(self::HUB));
        self::assertSame(WorkoutPartnershipStatusEnum::PENDING, $partnership->status);
        self::assertSame(self::PARTNER, $partnership->partner?->email);
    }

    public function testSavingAWorkoutWithoutPartnerSendsNothing(): void
    {
        $client = $this->login(self::HUB);

        $this->submitWorkout($client);

        self::assertNull($this->partnershipRepository()->findInvolvingWorkout($this->latestWorkoutOf(self::HUB)));
    }

    public function testAUserWhoIsNotAConnectionIsRejected(): void
    {
        $client = $this->login(self::HUB);
        $countBefore = \count($this->workoutsOf(self::HUB));

        $this->submitWorkout($client, [
            'workout' => [
                'partner' => $this->userId(self::USER_WITHOUT_CONNECTION),
            ],
        ]);

        self::assertCount($countBefore, $this->workoutsOf(self::HUB));
    }

    public function testEditingPreselectsThePendingPartnerAndLocksTheDate(): void
    {
        $client = $this->login(self::HUB);
        $workout = $this->requestPartner(self::PARTNER);

        $crawler = $client->request(Request::METHOD_GET, $this->editUrl($workout));

        self::assertSame($this->userId(self::PARTNER), $crawler->filter(self::PARTNER_SELECT . ' option[selected]')->attr('value'));
        self::assertNotNull($crawler->filter('input[name="workout[performedAt]"]')->attr('disabled'));
        self::assertSelectorTextContains('[data-test="partner-date-locked"]', 'retire la mention');
    }

    public function testAForgedDateIsIgnoredWhileTheDateIsLocked(): void
    {
        $client = $this->login(self::HUB);
        $workout = $this->requestPartner(self::PARTNER);
        $originalDay = $workout->performedAt->format('Y-m-d');
        $payload = $this->editPayload($client, $workout);
        $payload['workout']['performedAt'] = '2020-01-01';
        $payload['workout']['partner'] = $this->userId(self::PARTNER);

        $client->request(Request::METHOD_POST, $this->editUrl($workout), $payload);

        self::assertResponseRedirects();
        self::assertSame($originalDay, $this->reload($workout)->performedAt->format('Y-m-d'));
    }

    public function testChangingThePendingPartnerReplacesTheRequest(): void
    {
        $client = $this->login(self::HUB);
        $workout = $this->requestPartner(self::PARTNER);
        $payload = $this->editPayload($client, $workout);
        $payload['workout']['partner'] = $this->userId(self::OTHER_PARTNER);

        $client->request(Request::METHOD_POST, $this->editUrl($workout), $payload);

        self::assertResponseRedirects();
        self::assertSame(self::OTHER_PARTNER, $this->partnershipOf($workout)->partner?->email);
    }

    public function testClearingThePendingPartnerCancelsTheRequestAndFreesTheDate(): void
    {
        $client = $this->login(self::HUB);
        $workout = $this->requestPartner(self::PARTNER);
        $payload = $this->editPayload($client, $workout);
        $payload['workout']['partner'] = '';

        $client->request(Request::METHOD_POST, $this->editUrl($workout), $payload);

        self::assertNull($this->partnershipRepository()->findInvolvingWorkout($workout));
        $crawler = $client->request(Request::METHOD_GET, $this->editUrl($workout));
        self::assertNull($crawler->filter('input[name="workout[performedAt]"]')->attr('disabled'));
    }

    public function testAConfirmedPartnershipIsShownReadOnly(): void
    {
        $client = $this->login(self::HUB);
        $workout = $this->requestPartner(self::PARTNER, WorkoutPartnershipStatusEnum::CONFIRMED);

        $crawler = $client->request(Request::METHOD_GET, $this->editUrl($workout));

        self::assertCount(0, $crawler->filter(self::PARTNER_SELECT));
        self::assertSelectorTextContains('[data-test="partner-summary"]', 'user-connection-3');
        self::assertSelectorTextContains('[data-test="partner-summary"]', 'Confirmée');
    }

    private function requestPartner(
        string $partnerEmail,
        WorkoutPartnershipStatusEnum $status = WorkoutPartnershipStatusEnum::PENDING,
    ): Workout {
        $workout = $this->latestWorkoutOf(self::HUB);
        $partnership = new WorkoutPartnership($workout, $this->getUserByEmail($partnerEmail), new \DateTimeImmutable());
        $partnership->status = $status;
        $this->entityManager()->persist($partnership);
        $this->entityManager()->flush();

        return $workout;
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function submitWorkout(KernelBrowser $client, array $overrides = []): void
    {
        /** @var ExerciseRepository $exerciseRepository */
        $exerciseRepository = static::getContainer()->get(ExerciseRepository::class);

        WorkoutTestHelper::submitWorkout($client, $exerciseRepository, $overrides);
    }

    /**
     * @return array{workout: array<string, mixed>}
     */
    private function editPayload(KernelBrowser $client, Workout $workout): array
    {
        $crawler = $client->request(Request::METHOD_GET, $this->editUrl($workout));
        $token = $crawler->filter('input[name="workout[_token]"]')->attr('value') ?? throw new \LogicException('No CSRF token.');

        return WorkoutTestHelper::buildEditPayload($workout, $token);
    }

    private function editUrl(Workout $workout): string
    {
        return \sprintf('/fr/seance/%s/modifier', $workout->id);
    }

    private function partnershipOf(Workout $workout): WorkoutPartnership
    {
        return $this->partnershipRepository()->findInvolvingWorkout($workout)
            ?? throw new \LogicException('The workout has no partnership.');
    }

    private function latestWorkoutOf(string $email): Workout
    {
        return $this->workoutsOf($email)[0] ?? throw new \LogicException('No workout.');
    }

    /**
     * @return list<Workout>
     */
    private function workoutsOf(string $email): array
    {
        /** @var WorkoutRepository $repository */
        $repository = static::getContainer()->get(WorkoutRepository::class);

        /** @var list<Workout> $workouts */
        $workouts = $repository->findBy([
            'owner' => $this->getUserByEmail($email),
        ], [
            'id' => 'DESC',
        ]);

        return $workouts;
    }

    private function reload(Workout $workout): Workout
    {
        $this->entityManager()->clear();

        return $this->entityManager()->find(Workout::class, $workout->id) ?? throw new \LogicException('Workout gone.');
    }

    private function userId(string $email): string
    {
        return (string) $this->getUserByEmail($email)->id;
    }

    private function partnershipRepository(): WorkoutPartnershipRepository
    {
        /** @var WorkoutPartnershipRepository $repository */
        $repository = static::getContainer()->get(WorkoutPartnershipRepository::class);

        return $repository;
    }

    private function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        return $entityManager;
    }
}
