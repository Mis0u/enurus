<?php

declare(strict_types=1);

namespace App\Tests\Functional\Repository;

use App\Entity\Exercise;
use App\Entity\ExerciseSet;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use App\Enum\Entity\Workout\WorkoutMoodEnum;
use App\Repository\WorkoutStatsRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WorkoutStatsRepositoryTest extends KernelTestCase
{
    public function testFindIdsByUserAndDateRangeOnlyReturnsWorkoutsWithinRangeForTheOwner(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        /** @var WorkoutStatsRepository $workoutStatsRepository */
        $workoutStatsRepository = static::getContainer()->get(WorkoutStatsRepository::class);

        $user = $this->createTestUser($em);
        $otherUser = $this->createTestUser($em);
        $exercise = $this->createTestExercise($em);

        $inRange = $this->createTestWorkout($em, $user, $exercise, new \DateTimeImmutable('-2 days'), 1, 5);
        $outOfRange = $this->createTestWorkout($em, $user, $exercise, new \DateTimeImmutable('-90 days'), 1, 5);
        $otherUserWorkout = $this->createTestWorkout($em, $otherUser, $exercise, new \DateTimeImmutable('-2 days'), 1, 5);

        $ids = $workoutStatsRepository->findIdsByUserAndDateRange(
            $user,
            new \DateTimeImmutable('-10 days'),
            new \DateTimeImmutable('now'),
        );

        self::assertSame([(string) $inRange->id], $ids);

        $em->remove($inRange);
        $em->remove($outOfRange);
        $em->remove($otherUserWorkout);
        $em->remove($exercise);
        $em->remove($user);
        $em->remove($otherUser);
        $em->flush();
    }

    public function testFindOwnerIdsWithWorkoutCreatedSinceComparesCreationTimeNotPerformedAt(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        /** @var WorkoutStatsRepository $workoutStatsRepository */
        $workoutStatsRepository = static::getContainer()->get(WorkoutStatsRepository::class);

        $withNewWorkout = $this->createTestUser($em);
        $alreadySeen = $this->createTestUser($em);
        $notAsked = $this->createTestUser($em);
        $exercise = $this->createTestExercise($em);

        // Séance saisie maintenant mais datée d'il y a un mois : c'est la création qui compte.
        $backdated = $this->createTestWorkout($em, $withNewWorkout, $exercise, new \DateTimeImmutable('-30 days'), 1, 5);
        $seen = $this->createTestWorkout($em, $alreadySeen, $exercise, new \DateTimeImmutable('-1 day'), 1, 5);
        $ignored = $this->createTestWorkout($em, $notAsked, $exercise, new \DateTimeImmutable('-1 day'), 1, 5);

        $ownerIds = $workoutStatsRepository->findOwnerIdsWithWorkoutCreatedSince([
            (string) $withNewWorkout->id => new \DateTimeImmutable('-1 hour'),
            (string) $alreadySeen->id => new \DateTimeImmutable('+1 hour'),
        ]);

        self::assertSame([(string) $withNewWorkout->id], $ownerIds);

        foreach ([$backdated, $seen, $ignored, $exercise, $withNewWorkout, $alreadySeen, $notAsked] as $entity) {
            $em->remove($entity);
        }
        $em->flush();
    }

    public function testFindOwnerIdsWithWorkoutCreatedSinceWithoutOwnersRunsNoQuery(): void
    {
        self::bootKernel();

        /** @var WorkoutStatsRepository $workoutStatsRepository */
        $workoutStatsRepository = static::getContainer()->get(WorkoutStatsRepository::class);

        self::assertSame([], $workoutStatsRepository->findOwnerIdsWithWorkoutCreatedSince([]));
    }

    public function testFindOwnerIdsWithAnyWorkoutKeepsOnlyTheOwnersWhoLoggedAWorkout(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        /** @var WorkoutStatsRepository $workoutStatsRepository */
        $workoutStatsRepository = static::getContainer()->get(WorkoutStatsRepository::class);

        $active = $this->createTestUser($em);
        $withoutWorkout = $this->createTestUser($em);
        $notAsked = $this->createTestUser($em);
        $exercise = $this->createTestExercise($em);
        $this->createTestWorkout($em, $active, $exercise, new \DateTimeImmutable('-3 days'), 1, 5);
        $this->createTestWorkout($em, $active, $exercise, new \DateTimeImmutable('-1 day'), 1, 5);
        $this->createTestWorkout($em, $notAsked, $exercise, new \DateTimeImmutable('-1 day'), 1, 5);

        $ownerIds = $workoutStatsRepository->findOwnerIdsWithAnyWorkout([(string) $active->id, (string) $withoutWorkout->id]);

        self::assertSame([(string) $active->id], $ownerIds);
    }

    public function testFindOwnerIdsWithAnyWorkoutWithoutOwnersRunsNoQuery(): void
    {
        self::bootKernel();

        /** @var WorkoutStatsRepository $workoutStatsRepository */
        $workoutStatsRepository = static::getContainer()->get(WorkoutStatsRepository::class);

        self::assertSame([], $workoutStatsRepository->findOwnerIdsWithAnyWorkout([]));
    }

    public function testFindAllPerformedDatesByUserReturnsOneEntryPerWorkout(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        /** @var WorkoutStatsRepository $workoutStatsRepository */
        $workoutStatsRepository = static::getContainer()->get(WorkoutStatsRepository::class);

        $user = $this->createTestUser($em);
        $exercise = $this->createTestExercise($em);

        $workoutOne = $this->createTestWorkout($em, $user, $exercise, new \DateTimeImmutable('-2 days'), 1, 5);
        $workoutTwo = $this->createTestWorkout($em, $user, $exercise, new \DateTimeImmutable('-1 day'), 1, 5);

        $dates = $workoutStatsRepository->findAllPerformedDatesByUser($user);

        self::assertCount(2, $dates);

        $em->remove($workoutOne);
        $em->remove($workoutTwo);
        $em->remove($exercise);
        $em->remove($user);
        $em->flush();
    }

    public function testCountByUserAndDateCountsOnlyWorkoutsWithinTheRange(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        /** @var WorkoutStatsRepository $workoutStatsRepository */
        $workoutStatsRepository = static::getContainer()->get(WorkoutStatsRepository::class);

        $user = $this->createTestUser($em);
        $exercise = $this->createTestExercise($em);

        $inRange = $this->createTestWorkout($em, $user, $exercise, new \DateTimeImmutable('-2 days'), 1, 5);
        $outOfRange = $this->createTestWorkout($em, $user, $exercise, new \DateTimeImmutable('-90 days'), 1, 5);

        $count = $workoutStatsRepository->countByUserAndDate(
            $user,
            new \DateTimeImmutable('-10 days'),
            new \DateTimeImmutable('now'),
        );

        self::assertSame(1, $count);

        $em->remove($inRange);
        $em->remove($outOfRange);
        $em->remove($exercise);
        $em->remove($user);
        $em->flush();
    }

    public function testFindExerciseSetRepTotalsAggregatesAcrossAllSets(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        /** @var WorkoutStatsRepository $workoutStatsRepository */
        $workoutStatsRepository = static::getContainer()->get(WorkoutStatsRepository::class);

        $user = $this->createTestUser($em);
        $exercise = $this->createTestExercise($em);

        $workout = $this->createTestWorkout($em, $user, $exercise, new \DateTimeImmutable('-1 day'), setCount: 3, repsPerSet: 8);

        $totals = $workoutStatsRepository->findExerciseSetRepTotals($user);

        self::assertSame(1, $totals['exercises']);
        self::assertSame(3, $totals['sets']);
        self::assertSame(24, $totals['reps']);

        $em->remove($workout);
        $em->remove($exercise);
        $em->remove($user);
        $em->flush();
    }

    public function testFindExerciseCountByWorkoutIdsReturnsExerciseCountPerWorkout(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        /** @var WorkoutStatsRepository $workoutStatsRepository */
        $workoutStatsRepository = static::getContainer()->get(WorkoutStatsRepository::class);

        $user = $this->createTestUser($em);
        $exercise = $this->createTestExercise($em);

        $workout = $this->createTestWorkout($em, $user, $exercise, new \DateTimeImmutable('-1 day'), setCount: 1, repsPerSet: 5);

        $secondWorkoutExercise = new WorkoutExercise();
        $secondWorkoutExercise->exercise = $exercise;
        $secondWorkoutExercise->position = 1;
        $secondSet = new ExerciseSet();
        $secondSet->position = 0;
        $secondSet->weight = 20.0;
        $secondSet->reps = 5;
        $secondWorkoutExercise->addExerciseSet($secondSet);
        $workout->addWorkoutExercise($secondWorkoutExercise);
        $em->flush();

        $counts = $workoutStatsRepository->findExerciseCountByWorkoutIds([(string) $workout->id]);

        self::assertSame(2, $counts[(string) $workout->id]);

        $em->remove($workout);
        $em->remove($exercise);
        $em->remove($user);
        $em->flush();
    }

    public function testFindMostFrequentExerciseIdsSinceRanksByNumberOfSessions(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        /** @var WorkoutStatsRepository $workoutStatsRepository */
        $workoutStatsRepository = static::getContainer()->get(WorkoutStatsRepository::class);

        $user = $this->createTestUser($em);
        $otherUser = $this->createTestUser($em);
        $squat = $this->createTestExercise($em);
        $bench = $this->createTestExercise($em);
        $curl = $this->createTestExercise($em);
        $oldFavourite = $this->createTestExercise($em);

        foreach (['-1 day', '-3 days', '-5 days'] as $performedAt) {
            $this->createTestWorkout($em, $user, $squat, new \DateTimeImmutable($performedAt), 3, 5);
        }
        foreach (['-2 days', '-4 days'] as $performedAt) {
            $this->createTestWorkout($em, $user, $bench, new \DateTimeImmutable($performedAt), 3, 5);
        }
        $this->createTestWorkout($em, $user, $curl, new \DateTimeImmutable('-6 days'), 3, 5);
        foreach (['-100 days', '-101 days', '-102 days', '-103 days'] as $performedAt) {
            $this->createTestWorkout($em, $user, $oldFavourite, new \DateTimeImmutable($performedAt), 3, 5);
        }
        foreach (['-1 day', '-2 days', '-3 days', '-4 days'] as $performedAt) {
            $this->createTestWorkout($em, $otherUser, $curl, new \DateTimeImmutable($performedAt), 3, 5);
        }

        $ids = $workoutStatsRepository->findMostFrequentExerciseIdsSince($user, new \DateTimeImmutable('-60 days'), 2);

        // Classement par nombre de séances (jamais par nombre de séries), limité, sur la seule
        // période demandée et le seul propriétaire.
        self::assertSame([(string) $squat->id, (string) $bench->id], $ids);
    }

    public function testFindMostFrequentExerciseIdsSinceReturnsNothingWithoutRecentWorkout(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        /** @var WorkoutStatsRepository $workoutStatsRepository */
        $workoutStatsRepository = static::getContainer()->get(WorkoutStatsRepository::class);

        $user = $this->createTestUser($em);

        self::assertSame([], $workoutStatsRepository->findMostFrequentExerciseIdsSince($user, new \DateTimeImmutable('-60 days'), 8));
    }

    public function testFindMostFrequentExercisesInRangeCountsWorkoutsWithinBoundsOnly(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        /** @var WorkoutStatsRepository $workoutStatsRepository */
        $workoutStatsRepository = static::getContainer()->get(WorkoutStatsRepository::class);

        $user = $this->createTestUser($em);
        $squat = $this->createTestExercise($em);
        $bench = $this->createTestExercise($em);
        $afterRange = $this->createTestExercise($em);

        foreach (['2026-01-01 00:00:00', '2026-06-01 10:00:00', '2026-12-15 23:59:00'] as $performedAt) {
            $this->createTestWorkout($em, $user, $squat, new \DateTimeImmutable($performedAt), 4, 5);
        }
        $this->createTestWorkout($em, $user, $bench, new \DateTimeImmutable('2026-03-01 10:00:00'), 10, 5);
        foreach (['2026-12-16 00:00:00', '2026-12-17 10:00:00', '2026-12-18 10:00:00', '2026-12-19 10:00:00'] as $performedAt) {
            $this->createTestWorkout($em, $user, $afterRange, new \DateTimeImmutable($performedAt), 3, 5);
        }

        $exercises = $workoutStatsRepository->findMostFrequentExercisesInRange(
            $user,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new \DateTimeImmutable('2026-12-15 23:59:59'),
            3,
        );

        self::assertSame([
            [
                'name' => $squat->name,
                'isPublic' => true,
                'workoutCount' => 3,
            ],
            [
                'name' => $bench->name,
                'isPublic' => true,
                'workoutCount' => 1,
            ],
        ], $exercises);
    }

    public function testCountMoodsInRangeIgnoresWorkoutsWithoutMoodAndOutsideRange(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        /** @var WorkoutStatsRepository $workoutStatsRepository */
        $workoutStatsRepository = static::getContainer()->get(WorkoutStatsRepository::class);

        $user = $this->createTestUser($em);
        $exercise = $this->createTestExercise($em);
        $moods = [
            '2026-02-01 10:00:00' => WorkoutMoodEnum::EN_FORME,
            '2026-02-03 10:00:00' => WorkoutMoodEnum::EN_FORME,
            '2026-02-05 10:00:00' => WorkoutMoodEnum::FATIGUE,
            '2026-02-07 10:00:00' => null,
            '2026-12-20 10:00:00' => WorkoutMoodEnum::FATIGUE,
        ];

        foreach ($moods as $performedAt => $mood) {
            $workout = $this->createTestWorkout($em, $user, $exercise, new \DateTimeImmutable($performedAt), 1, 5);
            $workout->mood = $mood;
        }
        $em->flush();

        $counts = $workoutStatsRepository->countMoodsInRange(
            $user,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new \DateTimeImmutable('2026-12-15 23:59:59'),
        );

        self::assertEqualsCanonicalizing([
            WorkoutMoodEnum::EN_FORME->value => 2,
            WorkoutMoodEnum::FATIGUE->value => 1,
        ], $counts);
    }

    private function createTestUser(EntityManagerInterface $em): User
    {
        $user = new User();
        $user->email = \sprintf('stats-repository-test-%s@test.com', uniqid());
        $user->password = 'hashed';
        $user->nickname = 'StatsTestUser';
        $user->locale = 'fr';
        $user->lastLogin = new \DateTimeImmutable();

        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function createTestExercise(EntityManagerInterface $em): Exercise
    {
        $exercise = new Exercise();
        $exercise->name = 'Stats test exercise ' . uniqid();
        $exercise->isPublic = true;

        $em->persist($exercise);
        $em->flush();

        return $exercise;
    }

    private function createTestWorkout(
        EntityManagerInterface $em,
        User $user,
        Exercise $exercise,
        \DateTimeImmutable $performedAt,
        int $setCount,
        int $repsPerSet,
    ): Workout {
        $workout = new Workout();
        $workout->owner = $user;
        $workout->performedAt = $performedAt;

        $workoutExercise = new WorkoutExercise();
        $workoutExercise->exercise = $exercise;
        $workoutExercise->position = 0;
        $workout->addWorkoutExercise($workoutExercise);

        for ($i = 0; $i < $setCount; ++$i) {
            $set = new ExerciseSet();
            $set->position = $i;
            $set->weight = 20.0;
            $set->reps = $repsPerSet;
            $workoutExercise->addExerciseSet($set);
        }

        $em->persist($workout);
        $em->flush();

        return $workout;
    }
}
