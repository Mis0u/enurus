<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security\ProfileConnection;

use App\Entity\Exercise;
use App\Entity\ExerciseMuscle;
use App\Entity\ExerciseSet;
use App\Entity\MuscleGroup;
use App\Entity\ProfileConnection;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use App\Enum\Entity\ExerciceMuscle\MuscleTypeEnum;
use App\Enum\Entity\ProfileConnection\ProfileConnectionStatusEnum;
use App\Repository\ExerciseRepository;
use App\Tests\Functional\Helper\WorkoutTestHelper;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Une connexion acceptée dont le sujet partage ses séances, et une séance de ce sujet construite
 * pour le test (les séances des fixtures piochent leurs exercices au hasard).
 */
trait WorkoutCopyScenarioTrait
{
    private function shareWorkoutsWith(User $viewer, User $subject): ProfileConnection
    {
        $this->makeDiscoverable($viewer);
        $this->makeDiscoverable($subject);
        $subject->shareWorkouts = true;

        $connection = new ProfileConnection();
        $connection->requester = $viewer;
        $connection->addressee = $subject;
        $connection->status = ProfileConnectionStatusEnum::ACCEPTED;
        $this->entityManager()->persist($connection);
        $this->entityManager()->flush();

        return $connection;
    }

    private function makeDiscoverable(User $user): void
    {
        $user->isDiscoverable = true;
        $user->shareCode = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }

    /**
     * @param list<Exercise> $exercises
     */
    private function createWorkoutWith(User $owner, array $exercises): Workout
    {
        $workout = new Workout();
        $workout->owner = $owner;
        $workout->performedAt = new \DateTimeImmutable('2026-11-20 18:00');

        foreach ($exercises as $position => $exercise) {
            $workoutExercise = new WorkoutExercise();
            $workoutExercise->exercise = $exercise;
            $workoutExercise->position = $position;
            $workout->addWorkoutExercise($workoutExercise);

            $set = new ExerciseSet();
            $set->position = 0;
            $set->weight = 52.5;
            $set->reps = 10;
            $workoutExercise->addExerciseSet($set);
        }

        $this->entityManager()->persist($workout);
        $this->entityManager()->flush();

        return $workout;
    }

    private function createCustomExercise(User $owner, string $name, ?float $bodyweightPercent = null): Exercise
    {
        $exercise = new Exercise();
        $exercise->name = $name;
        $exercise->owner = $owner;
        $exercise->bodyweightPercent = $bodyweightPercent;

        $muscle = new ExerciseMuscle();
        $muscle->exercise = $exercise;
        $muscle->muscleGroup = $this->muscleGroup('name.glutes');
        $muscle->type = MuscleTypeEnum::PRIMARY;
        $exercise->exerciseMuscles->add($muscle);

        $this->entityManager()->persist($exercise);
        $this->entityManager()->flush();

        return $exercise;
    }

    private function publicWeightExercise(): Exercise
    {
        $exercise = $this->exerciseRepository()->find(WorkoutTestHelper::getPublicExerciseId($this->exerciseRepository()));

        return $exercise ?? throw new \LogicException('No public exercise in the fixtures.');
    }

    /**
     * @return array<int, Exercise>
     */
    private function exercisesOf(User $owner): array
    {
        return $this->exerciseRepository()->findBy([
            'owner' => $owner,
        ], [
            'name' => 'ASC',
        ]);
    }

    private function showUrl(ProfileConnection $connection, Workout $workout): string
    {
        return \sprintf('/fr/connexions/%s/seances/%s', $connection->id?->toRfc4122(), $workout->id?->toRfc4122());
    }

    private function copyUrl(ProfileConnection $connection, Workout $workout): string
    {
        return $this->showUrl($connection, $workout) . '/copier';
    }

    private function muscleGroup(string $name): MuscleGroup
    {
        return $this->entityManager()->getRepository(MuscleGroup::class)->findOneBy([
            'name' => $name,
        ]) ?? throw new \LogicException(\sprintf('Muscle group "%s" not seeded.', $name));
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
