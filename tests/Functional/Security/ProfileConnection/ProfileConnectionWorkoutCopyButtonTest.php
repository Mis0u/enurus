<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security\ProfileConnection;

use App\Tests\Functional\Security\Trait\FunctionalTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Bouton « Copier cette séance » et contenu des deux fenêtres préparé côté serveur, sur le détail
 * d'une séance d'une connexion.
 */
final class ProfileConnectionWorkoutCopyButtonTest extends WebTestCase
{
    use FunctionalTestTrait;
    use WorkoutCopyScenarioTrait;

    private const string VIEWER = 'user-fixture-11-workout@test.com';

    private const string SUBJECT = 'user-fixture-26-workout@test.com';

    public function testOffersToCopyTheWorkoutOfAConnection(): void
    {
        $client = $this->login(self::VIEWER);
        $subject = $this->getUserByEmail(self::SUBJECT);
        $connection = $this->shareWorkoutsWith($this->getUserByEmail(self::VIEWER), $subject);
        $workout = $this->createWorkoutWith($subject, [$this->publicWeightExercise()]);

        $client->request(Request::METHOD_GET, $this->showUrl($connection, $workout));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('button[data-action="click->profile-connection--workout-copy#copy"]');
    }

    public function testNeverOffersToCopyOneOfYourOwnWorkouts(): void
    {
        $client = $this->login(self::VIEWER);
        $workout = $this->createWorkoutWith($this->getUserByEmail(self::VIEWER), [$this->publicWeightExercise()]);

        $client->request(Request::METHOD_GET, \sprintf('/fr/seance/%s', $workout->id?->toRfc4122()));

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('button[data-action="click->profile-connection--workout-copy#copy"]');
    }

    public function testSummarizesTheExercisesAddedToTheLibraryWithTheirMuscles(): void
    {
        $client = $this->login(self::VIEWER);
        $viewer = $this->getUserByEmail(self::VIEWER);
        $subject = $this->getUserByEmail(self::SUBJECT);
        $connection = $this->shareWorkoutsWith($viewer, $subject);
        $workout = $this->createWorkoutWith($subject, [$this->createCustomExercise($subject, 'Hip thrust élastique')]);

        $crawler = $client->request(Request::METHOD_GET, $this->showUrl($connection, $workout));

        $summary = $crawler->filter('template[data-profile-connection--workout-copy-target="summary"]');
        self::assertCount(1, $summary);
        self::assertStringContainsString('Hip thrust élastique', (string) $summary->html());
        self::assertStringContainsString('Fessiers', (string) $summary->html());
    }

    public function testHasNoSummaryWhenEveryExerciseIsAlreadyAvailable(): void
    {
        $client = $this->login(self::VIEWER);
        $subject = $this->getUserByEmail(self::SUBJECT);
        $connection = $this->shareWorkoutsWith($this->getUserByEmail(self::VIEWER), $subject);
        $workout = $this->createWorkoutWith($subject, [$this->publicWeightExercise()]);

        $client->request(Request::METHOD_GET, $this->showUrl($connection, $workout));

        self::assertSelectorNotExists('template[data-profile-connection--workout-copy-target="summary"]');
        self::assertSelectorNotExists('template[data-profile-connection--workout-copy-target="bodyweight"]');
    }

    public function testListsTheExercisesRequiringABodyweightWhenTheViewerHasNone(): void
    {
        $client = $this->login(self::VIEWER);
        $viewer = $this->getUserByEmail(self::VIEWER);
        $viewer->bodyweightKg = null;
        $subject = $this->getUserByEmail(self::SUBJECT);
        $connection = $this->shareWorkoutsWith($viewer, $subject);
        $workout = $this->createWorkoutWith($subject, [
            $this->createCustomExercise($subject, 'Pompes déclinées bouton', bodyweightPercent: 70.0),
        ]);

        $crawler = $client->request(Request::METHOD_GET, $this->showUrl($connection, $workout));

        $bodyweight = $crawler->filter('template[data-profile-connection--workout-copy-target="bodyweight"]');
        self::assertCount(1, $bodyweight);
        self::assertStringContainsString('Pompes déclinées bouton', (string) $bodyweight->html());
    }
}
