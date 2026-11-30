<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ProfileSharing\WorkoutCopy;

use App\Entity\Exercise;
use App\Entity\ExerciseMuscle;
use App\Entity\ExerciseSet;
use App\Entity\MuscleGroup;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use App\Enum\Entity\ExerciceMuscle\MuscleTypeEnum;
use App\Enum\Entity\Exercise\MeasurementType;
use Symfony\Component\Uid\Uuid;

/**
 * Entités en mémoire (jamais persistées) pour les tests unitaires de la copie de séance.
 */
trait BuildsWorkoutCopyEntitiesTrait
{
    private function user(string $nickname = 'viewer', ?float $bodyweightKg = 80.0): User
    {
        $user = new User();
        $user->nickname = $nickname;
        $user->locale = 'fr';
        $user->bodyweightKg = $bodyweightKg;

        return $user;
    }

    private function publicExercise(string $name = 'exercise.bench_press'): Exercise
    {
        $exercise = $this->exercise($name);
        $exercise->isPublic = true;

        return $exercise;
    }

    private function customExercise(
        User $owner,
        string $name,
        MeasurementType $measurementType = MeasurementType::WEIGHT_REPS,
        bool $archived = false,
    ): Exercise {
        $exercise = $this->exercise($name);
        $exercise->owner = $owner;
        $exercise->measurementType = $measurementType;
        $exercise->archived = $archived;

        return $exercise;
    }

    private function exercise(string $name): Exercise
    {
        $exercise = new Exercise();
        $exercise->id = Uuid::v7();
        $exercise->name = $name;

        return $exercise;
    }

    private function addMuscle(Exercise $exercise, string $muscleName, MuscleTypeEnum $type): MuscleGroup
    {
        $muscleGroup = new MuscleGroup();
        $muscleGroup->name = $muscleName;

        $exerciseMuscle = new ExerciseMuscle();
        $exerciseMuscle->exercise = $exercise;
        $exerciseMuscle->muscleGroup = $muscleGroup;
        $exerciseMuscle->type = $type;
        $exercise->exerciseMuscles->add($exerciseMuscle);

        return $muscleGroup;
    }

    /**
     * @param list<Exercise> $exercises un exercice par position, dans l'ordre
     */
    private function workout(User $owner, array $exercises): Workout
    {
        $workout = new Workout();
        $workout->owner = $owner;
        $workout->performedAt = new \DateTimeImmutable('2026-11-20 18:00');

        foreach ($exercises as $position => $exercise) {
            $this->addWorkoutExercise($workout, $exercise, $position);
        }

        return $workout;
    }

    private function addWorkoutExercise(Workout $workout, Exercise $exercise, int $position): WorkoutExercise
    {
        $workoutExercise = new WorkoutExercise();
        $workoutExercise->exercise = $exercise;
        $workoutExercise->position = $position;
        $workout->addWorkoutExercise($workoutExercise);

        return $workoutExercise;
    }

    private function addSet(
        WorkoutExercise $workoutExercise,
        int $position,
        float $weight = 0.0,
        int $reps = 0,
        ?int $duration = null,
        ?int $distance = null,
    ): void {
        $set = new ExerciseSet();
        $set->position = $position;
        $set->weight = $weight;
        $set->reps = $reps;
        $set->duration = $duration;
        $set->distance = $distance;
        $workoutExercise->addExerciseSet($set);
    }
}
