<?php

declare(strict_types=1);

namespace App\Tests\Functional\Service\WorkoutPartnership;

use App\Entity\Exercise;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Repository\ExerciseRepository;
use App\Repository\UserRepository;
use App\Service\WorkoutPartnership\WorkoutPartnershipInboxBuilder;
use App\Service\WorkoutPartnership\WorkoutPartnershipInboxEntry;
use App\Tests\Functional\Helper\WorkoutTestHelper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Données des « Séances à confirmer », contre la vraie base (requêtes du repository et aperçu de
 * reprise compris).
 */
final class WorkoutPartnershipInboxBuilderTest extends KernelTestCase
{
    private const string PARTNER = 'user-fixture-26-workout@test.com';

    private const string REQUESTER = 'user-fixture-connection-6@test.com';

    private const string REQUESTER_WORKOUT_DATE = '-400 days 07:00';

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager = $entityManager;
    }

    public function testDescribesTheRequesterWorkoutAndItsCounters(): void
    {
        $partnership = $this->createPendingRequest();

        $entry = $this->buildFor(self::PARTNER)[0] ?? throw new \LogicException('No entry.');

        self::assertSame($partnership, $entry->partnership);
        self::assertSame(self::REQUESTER, $entry->requester->email);
        self::assertSame($partnership->requesterWorkout, $entry->requesterWorkout);
        self::assertSame(1, $entry->exerciseCount);
        self::assertSame(2, $entry->setCount);
        self::assertSame([], $entry->copyPreview['bodyweightExerciseNames']);
    }

    public function testOffersOnlyTheFreeWorkoutsOfTheSameDay(): void
    {
        $this->createPendingRequest();
        $sameDay = $this->persistWorkout(self::PARTNER, '-400 days 18:00');
        $this->persistWorkout(self::PARTNER, '-399 days 18:00');
        $alreadyLinked = $this->persistWorkout(self::PARTNER, '-400 days 20:00');
        $this->entityManager->persist(new WorkoutPartnership($alreadyLinked, $this->user(self::REQUESTER), new \DateTimeImmutable()));
        $this->entityManager->flush();

        $entry = $this->buildFor(self::PARTNER)[0] ?? throw new \LogicException('No entry.');

        self::assertSame([$sameDay], $entry->linkableWorkouts);
    }

    public function testListsNothingForTheRequester(): void
    {
        $this->createPendingRequest();

        self::assertSame([], $this->buildFor(self::REQUESTER));
    }

    /**
     * @return list<WorkoutPartnershipInboxEntry>
     */
    private function buildFor(string $email): array
    {
        /** @var WorkoutPartnershipInboxBuilder $builder */
        $builder = static::getContainer()->get(WorkoutPartnershipInboxBuilder::class);

        return $builder->build($this->user($email));
    }

    private function createPendingRequest(): WorkoutPartnership
    {
        $partnership = new WorkoutPartnership(
            $this->persistWorkout(self::REQUESTER, self::REQUESTER_WORKOUT_DATE),
            $this->user(self::PARTNER),
            new \DateTimeImmutable(),
        );
        $this->entityManager->persist($partnership);
        $this->entityManager->flush();

        return $partnership;
    }

    private function persistWorkout(string $ownerEmail, string $performedAt): Workout
    {
        return WorkoutTestHelper::persistPastWorkout(
            $this->entityManager,
            $this->user($ownerEmail),
            $this->publicExercise(),
            $performedAt,
            [[60.0, 10], [70.0, 8]],
        );
    }

    private function user(string $email): User
    {
        /** @var UserRepository $repository */
        $repository = static::getContainer()->get(UserRepository::class);

        return $repository->findOneByEmail($email) ?? throw new \LogicException('Unknown user.');
    }

    private function publicExercise(): Exercise
    {
        /** @var ExerciseRepository $repository */
        $repository = static::getContainer()->get(ExerciseRepository::class);

        return $repository->find(WorkoutTestHelper::getPublicExerciseId($repository))
            ?? throw new \LogicException('No public exercise.');
    }
}
