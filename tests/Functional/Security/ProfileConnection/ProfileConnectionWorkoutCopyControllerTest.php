<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security\ProfileConnection;

use App\Entity\Exercise;
use App\Entity\ProfileConnection;
use App\Entity\Workout;
use App\Tests\Functional\Security\Trait\FunctionalTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

final class ProfileConnectionWorkoutCopyControllerTest extends WebTestCase
{
    use FunctionalTestTrait;
    use WorkoutCopyScenarioTrait;

    private const string VIEWER = 'user-fixture-11-workout@test.com';

    private const string SUBJECT = 'user-fixture-26-workout@test.com';

    private const string COPY_TOKEN_SELECTOR = '[data-profile-connection--workout-copy-csrf-token-value]';

    private const string COPY_TOKEN_ATTRIBUTE = 'data-profile-connection--workout-copy-csrf-token-value';

    public function testAnonymousVisitorIsRedirectedToLogin(): void
    {
        $client = static::createClient();
        $subject = $this->getUserByEmail(self::SUBJECT);
        $connection = $this->shareWorkoutsWith($this->getUserByEmail(self::VIEWER), $subject);
        $workout = $this->createWorkoutWith($subject, [$this->publicWeightExercise()]);

        $client->request(Request::METHOD_POST, $this->copyUrl($connection, $workout));

        self::assertResponseRedirects('/fr/connexion');
    }

    public function testCopiesTheWorkoutIntoADraftAndAddsTheMissingExerciseToTheLibrary(): void
    {
        $client = $this->login(self::VIEWER);
        [$connection, $workout] = $this->scenarioWithCustomExercise('Hip thrust élastique');
        $token = $this->copyToken($client, $connection, $workout);

        $this->copyRequest($client, $this->copyUrl($connection, $workout), $token);

        self::assertResponseIsSuccessful();
        $copies = $this->exercisesNamed('Hip thrust élastique', self::VIEWER);
        self::assertCount(1, $copies);
        $response = $this->jsonResponse($client);
        self::assertSame('/fr/enregistre-seance', $response['redirectUrl']);
        self::assertSame('Séance copiée depuis ' . $this->getUserByEmail(self::SUBJECT)->nickname, $response['notice']);
        self::assertSame([[
            'exerciseId' => (string) $copies[0]->id,
            'sets' => [[
                'weight' => 52.5,
                'reps' => 10,
                'duration' => null,
                'distance' => null,
            ]],
            'prefilled' => false,
        ]], $response['draft']);
    }

    public function testRefusesTheCopyWithoutBodyweightAndAddsNothing(): void
    {
        $client = $this->login(self::VIEWER);
        $viewer = $this->getUserByEmail(self::VIEWER);
        $subject = $this->getUserByEmail(self::SUBJECT);
        $viewer->bodyweightKg = null;
        $connection = $this->shareWorkoutsWith($viewer, $subject);
        $workout = $this->createWorkoutWith($subject, [
            $this->createCustomExercise($subject, 'Pompes déclinées copie', bodyweightPercent: 70.0),
        ]);
        $token = $this->copyToken($client, $connection, $workout);

        $this->copyRequest($client, $this->copyUrl($connection, $workout), $token);

        self::assertResponseStatusCodeSame(422);
        $message = $this->jsonResponse($client)['message'];
        self::assertIsString($message);
        self::assertStringContainsString('poids', $message);
        self::assertSame([], $this->exercisesNamed('Pompes déclinées copie', self::VIEWER));
    }

    public function testRejectsARequestThatIsNotXhr(): void
    {
        $client = $this->login(self::VIEWER);
        [$connection, $workout] = $this->scenarioWithCustomExercise('Hip thrust non xhr');

        $client->request(Request::METHOD_POST, $this->copyUrl($connection, $workout));

        self::assertResponseStatusCodeSame(400);
        self::assertSame([], $this->exercisesNamed('Hip thrust non xhr', self::VIEWER));
    }

    public function testRejectsAnInvalidCsrfToken(): void
    {
        $client = $this->login(self::VIEWER);
        [$connection, $workout] = $this->scenarioWithCustomExercise('Hip thrust jeton');

        $this->copyRequest($client, $this->copyUrl($connection, $workout), 'invalid-token');

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->exercisesNamed('Hip thrust jeton', self::VIEWER));
    }

    public function testDeniedWhenTheSubjectStoppedSharingWorkouts(): void
    {
        $client = $this->login(self::VIEWER);
        [$connection, $workout] = $this->scenarioWithCustomExercise('Hip thrust partage coupé');
        $token = $this->copyToken($client, $connection, $workout);
        $this->getUserByEmail(self::SUBJECT)->shareWorkouts = false;
        $this->entityManager()->flush();

        $this->copyRequest($client, $this->copyUrl($connection, $workout), $token);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAWorkoutOfSomeoneElseIsNotFound(): void
    {
        $client = $this->login(self::VIEWER);
        $viewer = $this->getUserByEmail(self::VIEWER);
        [$connection, $workout] = $this->scenarioWithCustomExercise('Hip thrust autre');
        $token = $this->copyToken($client, $connection, $workout);
        $viewerWorkout = $this->createWorkoutWith($viewer, [$this->publicWeightExercise()]);

        $this->copyRequest($client, $this->copyUrl($connection, $viewerWorkout), $token);

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return array{ProfileConnection, Workout}
     */
    private function scenarioWithCustomExercise(string $exerciseName): array
    {
        $viewer = $this->getUserByEmail(self::VIEWER);
        $subject = $this->getUserByEmail(self::SUBJECT);
        $viewer->bodyweightKg = 80.0;
        $connection = $this->shareWorkoutsWith($viewer, $subject);

        return [$connection, $this->createWorkoutWith($subject, [$this->createCustomExercise($subject, $exerciseName)])];
    }

    private function copyToken(KernelBrowser $client, ProfileConnection $connection, Workout $workout): string
    {
        return $this->csrfTokenFromPage($client, $this->showUrl($connection, $workout), self::COPY_TOKEN_SELECTOR, self::COPY_TOKEN_ATTRIBUTE);
    }

    private function copyRequest(KernelBrowser $client, string $url, string $csrfToken): void
    {
        $client->request(Request::METHOD_POST, $url, [], [], [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
            'HTTP_X-CSRF-Token' => $csrfToken,
        ]);
    }

    /**
     * @return array<mixed>
     */
    private function jsonResponse(KernelBrowser $client): array
    {
        $response = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        if (! \is_array($response)) {
            throw new \LogicException('The copy response is not a JSON object.');
        }

        return $response;
    }

    /**
     * @return list<Exercise>
     */
    private function exercisesNamed(string $name, string $ownerEmail): array
    {
        return array_values(array_filter(
            $this->exercisesOf($this->getUserByEmail($ownerEmail)),
            static fn (Exercise $exercise): bool => $exercise->name === $name,
        ));
    }
}
