<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Exercise;
use App\Entity\ExerciseMuscle;
use App\Entity\ExerciseSet;
use App\Entity\MuscleGroup;
use App\Entity\ProfileConnection;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use App\Enum\Entity\ExerciceMuscle\MuscleTypeEnum;
use App\Enum\Entity\Exercise\MeasurementType;
use App\Enum\Entity\ProfileConnection\ProfileConnectionStatusEnum;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Un utilisateur ("hub") connecté (ACCEPTED) à 10 comptes dédiés, pour visualiser la liste
 * déroulante de « Mes connexions » au-delà du seuil de 5 entrées. Comptes dédiés plutôt que
 * réutilisation des utilisateurs indexés de `UserFixtures` : plusieurs tests fonctionnels
 * s'appuient sur leur état `isDiscoverable` par défaut (`false`), qu'une connexion fixture aurait
 * changé et cassé silencieusement ces tests.
 *
 * `user-connection-0` a une séance créée après la dernière visite du hub : point « nouvelle
 * séance » visible sur sa ligne quand on se connecte en hub.
 *
 * Copie de séance (connecté en hub, qui n'a pas de poids de corps) : `user-connection-0` partage
 * aussi une séance faite de ses exercices perso (récapitulatif des exercices ajoutés), et
 * `user-connection-1` une séance avec un exercice au poids de corps (copie bloquée).
 */
class ProfileConnectionFixtures extends Fixture implements DependentFixtureInterface
{
    public const string HUB_USER_EMAIL = 'user-fixture-26-workout@test.com';

    public const string CONNECTION_REFERENCE_PREFIX = 'user-connection-';

    private const int OTHER_USERS_COUNT = 10;

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        /** @var User $hub */
        $hub = $this->getReference(UserFixtures::REFERENCE_PREFIX . self::HUB_USER_EMAIL, User::class);
        $this->makeDiscoverable($hub, 'HUBCDE');
        $now = new \DateTimeImmutable();

        for ($index = 0; self::OTHER_USERS_COUNT > $index; ++$index) {
            $other = $this->createUser($index);
            $this->makeDiscoverable($other, \sprintf('CNCT%02d', $index));
            $manager->persist($other);
            $this->addReference(self::CONNECTION_REFERENCE_PREFIX . $index, $other);

            $connection = new ProfileConnection();
            $connection->requester = $hub;
            $connection->addressee = $other;
            $connection->status = ProfileConnectionStatusEnum::ACCEPTED;
            $connection->markSeenByBothParties($now);

            $manager->persist($connection);

            if (0 === $index) {
                $connection->markSeenBy($hub, $now->modify('-1 day'));
                $manager->persist($this->createWorkout($other));
                $this->shareWorkoutWithCustomExercises($manager, $other);
            }

            if (1 === $index) {
                $this->shareWorkoutWithBodyweightExercise($manager, $other);
            }
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [UserFixtures::class, MuscleGroupFixtures::class, ExerciseFixtures::class, WorkoutFixtures::class];
    }

    private function shareWorkoutWithCustomExercises(ObjectManager $manager, User $owner): void
    {
        $owner->shareWorkouts = true;
        $hipThrust = $this->createCustomExercise($owner, 'Hip thrust élastique', [
            'name.glutes' => MuscleTypeEnum::PRIMARY,
            'name.hamstrings' => MuscleTypeEnum::SECONDARY,
        ]);
        $pullover = $this->createCustomExercise($owner, 'Pull-over poulie haute', [
            'name.lats' => MuscleTypeEnum::PRIMARY,
            'name.triceps' => MuscleTypeEnum::SECONDARY,
        ]);
        $manager->persist($hipThrust);
        $manager->persist($pullover);
        $manager->persist($this->createWorkoutWith($owner, 'yesterday 18:00', [$hipThrust, $pullover]));
    }

    private function shareWorkoutWithBodyweightExercise(ObjectManager $manager, User $owner): void
    {
        $owner->shareWorkouts = true;
        $manager->persist($this->createWorkoutWith($owner, 'yesterday 07:30', [$this->findBodyweightExercise()]));
    }

    /**
     * @param array<string, MuscleTypeEnum> $muscleTypesByName
     */
    private function createCustomExercise(User $owner, string $name, array $muscleTypesByName): Exercise
    {
        $exercise = new Exercise();
        $exercise->name = $name;
        $exercise->owner = $owner;

        foreach ($muscleTypesByName as $muscleName => $type) {
            $muscle = new ExerciseMuscle();
            $muscle->exercise = $exercise;
            $muscle->muscleGroup = $this->getReference(MuscleGroupFixtures::REFERENCE_PREFIX . $muscleName, MuscleGroup::class);
            $muscle->type = $type;
            $exercise->exerciseMuscles->add($muscle);
        }

        return $exercise;
    }

    /**
     * @param list<Exercise> $exercises trois séries chacun
     */
    private function createWorkoutWith(User $owner, string $performedAt, array $exercises): Workout
    {
        $workout = new Workout();
        $workout->owner = $owner;
        $workout->performedAt = new \DateTimeImmutable($performedAt);

        foreach ($exercises as $position => $exercise) {
            $workoutExercise = new WorkoutExercise();
            $workoutExercise->exercise = $exercise;
            $workoutExercise->position = $position;
            $workout->addWorkoutExercise($workoutExercise);
            $this->addSets($workoutExercise, [[40.0, 12], [50.0, 10], [55.0, 8]]);
        }

        return $workout;
    }

    /**
     * @param list<array{float, int}> $weightRepsSets
     */
    private function addSets(WorkoutExercise $workoutExercise, array $weightRepsSets): void
    {
        foreach ($weightRepsSets as $position => [$weight, $reps]) {
            $set = new ExerciseSet();
            $set->position = $position;
            $set->weight = $weight;
            $set->reps = $reps;
            $workoutExercise->addExerciseSet($set);
        }
    }

    private function findBodyweightExercise(): Exercise
    {
        for ($index = 0; $this->hasReference(ExerciseFixtures::REFERENCE_PREFIX . $index, Exercise::class); ++$index) {
            $exercise = $this->getReference(ExerciseFixtures::REFERENCE_PREFIX . $index, Exercise::class);

            if (null !== $exercise->bodyweightPercent) {
                return $exercise;
            }
        }

        throw new \LogicException('No bodyweight exercise found in the fixtures.');
    }

    private function createUser(int $index): User
    {
        $user = new User();
        $user->email = \sprintf('user-fixture-connection-%d@test.com', $index);
        $user->nickname = \sprintf('user-connection-%d', $index);
        $user->createdBy = $user;
        $user->lastLogin = new \DateTimeImmutable();
        $user->password = $this->passwordHasher->hashPassword($user, 'pass_1234');
        $user->isVerified = true;

        return $user;
    }

    private function createWorkout(User $owner): Workout
    {
        $workout = new Workout();
        $workout->owner = $owner;
        $workout->performedAt = new \DateTimeImmutable('today 08:00');

        $workoutExercise = new WorkoutExercise();
        $workoutExercise->exercise = $this->findWeightRepsExercise();
        $workoutExercise->position = 0;
        $workout->addWorkoutExercise($workoutExercise);

        $set = new ExerciseSet();
        $set->position = 0;
        $set->weight = 60.0;
        $set->reps = 10;
        $workoutExercise->addExerciseSet($set);

        return $workout;
    }

    private function findWeightRepsExercise(): Exercise
    {
        for ($index = 0; $this->hasReference(ExerciseFixtures::REFERENCE_PREFIX . $index, Exercise::class); ++$index) {
            $exercise = $this->getReference(ExerciseFixtures::REFERENCE_PREFIX . $index, Exercise::class);

            if (MeasurementType::WEIGHT_REPS === $exercise->measurementType) {
                return $exercise;
            }
        }

        throw new \LogicException('No weight/reps exercise found in the fixtures.');
    }

    private function makeDiscoverable(User $user, string $shareCode): void
    {
        $user->isDiscoverable = true;
        $user->shareCode = $shareCode;
    }
}
