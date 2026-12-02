<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Exercise;
use App\Entity\ExerciseSet;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\Exercise\MeasurementType;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Séance à deux en attente, pour tester à la main : `user-connection-2` a fait sa séance
 * aujourd'hui et désigne le hub (`user-fixture-26-workout`, connecté en ACCEPTED) comme
 * partenaire. Connecté en hub, la demande attend sa réponse.
 *
 * Dev seulement : la base de test recharge les mêmes fixtures, et une séance de plus chez une
 * connexion du hub pourrait fausser des tests existants.
 */
final class WorkoutPartnershipFixtures extends Fixture implements DependentFixtureInterface
{
    private const int REQUESTER_CONNECTION_INDEX = 2;

    private const int EXERCISE_COUNT = 3;

    /**
     * @var list<array{float, int}>
     */
    private const array SETS = [[60.0, 10], [70.0, 8], [75.0, 6]];

    public function __construct(
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        if ('dev' !== $this->environment) {
            return;
        }

        $requester = $this->getReference(
            ProfileConnectionFixtures::CONNECTION_REFERENCE_PREFIX . self::REQUESTER_CONNECTION_INDEX,
            User::class,
        );
        $hub = $this->getReference(UserFixtures::REFERENCE_PREFIX . ProfileConnectionFixtures::HUB_USER_EMAIL, User::class);

        $workout = $this->createWorkout($requester);
        $manager->persist($workout);
        $manager->persist(new WorkoutPartnership($workout, $hub, new \DateTimeImmutable('-1 hour')));
        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [ProfileConnectionFixtures::class];
    }

    private function createWorkout(User $owner): Workout
    {
        $workout = new Workout();
        $workout->owner = $owner;
        $workout->performedAt = new \DateTimeImmutable('today 07:00');

        foreach ($this->findWeightRepsExercises() as $position => $exercise) {
            $workoutExercise = new WorkoutExercise();
            $workoutExercise->exercise = $exercise;
            $workoutExercise->position = $position;
            $workout->addWorkoutExercise($workoutExercise);
            $this->addSets($workoutExercise);
        }

        return $workout;
    }

    private function addSets(WorkoutExercise $workoutExercise): void
    {
        foreach (self::SETS as $position => [$weight, $reps]) {
            $set = new ExerciseSet();
            $set->position = $position;
            $set->weight = $weight;
            $set->reps = $reps;
            $workoutExercise->addExerciseSet($set);
        }
    }

    /**
     * @return list<Exercise>
     */
    private function findWeightRepsExercises(): array
    {
        $exercises = [];

        for ($index = 0; self::EXERCISE_COUNT > \count($exercises) && $this->hasReference(ExerciseFixtures::REFERENCE_PREFIX . $index, Exercise::class); ++$index) {
            $exercise = $this->getReference(ExerciseFixtures::REFERENCE_PREFIX . $index, Exercise::class);

            if (MeasurementType::WEIGHT_REPS === $exercise->measurementType) {
                $exercises[] = $exercise;
            }
        }

        return $exercises;
    }
}
