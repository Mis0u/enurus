<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ProfileSharing\WorkoutCopy;

use App\Enum\Entity\ExerciceMuscle\MuscleTypeEnum;
use App\Enum\Entity\Exercise\MeasurementType;
use App\Service\ProfileSharing\WorkoutCopy\ExerciseCloner;
use PHPUnit\Framework\TestCase;

final class ExerciseClonerTest extends TestCase
{
    use BuildsWorkoutCopyEntitiesTrait;

    public function testCopiesTheExerciseIntoTheLibraryOfTheNewOwnerUnderTheGivenName(): void
    {
        $friend = $this->user('friend');
        $viewer = $this->user();
        $source = $this->customExercise($friend, 'Pompes lestées', MeasurementType::WEIGHT_REPS, archived: true);
        $source->description = 'Mains largeur épaules';
        $source->bodyweightPercent = 70.0;

        $clone = new ExerciseCloner()->cloneFor($source, $viewer, 'Pompes lestées (Copie de friend)');

        self::assertNotSame($source, $clone);
        self::assertNull($clone->id);
        self::assertSame('Pompes lestées (Copie de friend)', $clone->name);
        self::assertSame('Mains largeur épaules', $clone->description);
        self::assertSame(MeasurementType::WEIGHT_REPS, $clone->measurementType);
        self::assertSame(70.0, $clone->bodyweightPercent);
        self::assertSame($viewer, $clone->owner);
        self::assertFalse($clone->isPublic);
        self::assertFalse($clone->archived);
    }

    public function testKeepsTheMeasurementTypeOfTheSource(): void
    {
        $source = $this->customExercise($this->user('friend'), 'Gainage', MeasurementType::TIME);

        $clone = new ExerciseCloner()->cloneFor($source, $this->user(), 'Gainage');

        self::assertSame(MeasurementType::TIME, $clone->measurementType);
    }

    public function testCopiesTheWorkedMusclesWithoutSharingThemWithTheSource(): void
    {
        $source = $this->customExercise($this->user('friend'), 'Hip thrust');
        $glutes = $this->addMuscle($source, 'muscle.glutes', MuscleTypeEnum::PRIMARY);
        $hamstrings = $this->addMuscle($source, 'muscle.hamstrings', MuscleTypeEnum::SECONDARY);

        $clone = new ExerciseCloner()->cloneFor($source, $this->user(), 'Hip thrust');

        $muscles = $clone->exerciseMuscles->toArray();
        self::assertCount(2, $muscles);
        self::assertSame($clone, $muscles[0]->exercise);
        self::assertSame($glutes, $muscles[0]->muscleGroup);
        self::assertSame(MuscleTypeEnum::PRIMARY, $muscles[0]->type);
        self::assertSame($hamstrings, $muscles[1]->muscleGroup);
        self::assertSame(MuscleTypeEnum::SECONDARY, $muscles[1]->type);
        self::assertNotContains($muscles[0], $source->exerciseMuscles->toArray());
    }
}
