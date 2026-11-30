<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ProfileSharing\WorkoutCopy;

use App\Entity\Exercise;
use App\Enum\Entity\Exercise\MeasurementType;
use App\Service\Exercise\ExerciseNameNormalizer;
use App\Service\ProfileSharing\WorkoutCopy\CopyTargetExerciseIndex;
use PHPUnit\Framework\TestCase;

final class CopyTargetExerciseIndexTest extends TestCase
{
    use BuildsWorkoutCopyEntitiesTrait;

    public function testFindsAnExerciseWhateverTheCaseOfItsName(): void
    {
        $hipThrust = $this->customExercise($this->user(), 'Hip Thrust');

        $index = $this->index([$hipThrust]);

        self::assertTrue($index->hasName('hip thrust '));
        self::assertSame($hipThrust, $index->findMatching('HIP THRUST', MeasurementType::WEIGHT_REPS));
    }

    public function testFindsNothingForAnotherMeasurementType(): void
    {
        $index = $this->index([$this->customExercise($this->user(), 'Gainage', MeasurementType::TIME)]);

        self::assertTrue($index->hasName('Gainage'));
        self::assertNull($index->findMatching('Gainage', MeasurementType::WEIGHT_REPS));
    }

    public function testPrefersAnActiveExerciseOverAnArchivedOne(): void
    {
        $viewer = $this->user();
        $archived = $this->customExercise($viewer, 'Hip thrust', archived: true);
        $active = $this->customExercise($viewer, 'Hip thrust');

        $index = $this->index([$archived, $active]);

        self::assertSame($active, $index->findMatching('Hip thrust', MeasurementType::WEIGHT_REPS));
    }

    public function testFindsAnArchivedExerciseWhenNoActiveOneMatches(): void
    {
        $archived = $this->customExercise($this->user(), 'Hip thrust', archived: true);

        $index = $this->index([$archived]);

        self::assertSame($archived, $index->findMatching('Hip thrust', MeasurementType::WEIGHT_REPS));
    }

    public function testKnowsAnExerciseAddedAfterItsCreation(): void
    {
        $index = $this->index([]);
        $planned = $this->customExercise($this->user(), 'Hip thrust');

        $index->add($planned);

        self::assertSame($planned, $index->findMatching('hip thrust', MeasurementType::WEIGHT_REPS));
    }

    public function testKnowsNothingOfAnUnknownName(): void
    {
        $index = $this->index([$this->customExercise($this->user(), 'Hip thrust')]);

        self::assertFalse($index->hasName('Squat bulgare'));
        self::assertNull($index->findMatching('Squat bulgare', MeasurementType::WEIGHT_REPS));
    }

    /**
     * @param list<Exercise> $exercises
     */
    private function index(array $exercises): CopyTargetExerciseIndex
    {
        return new CopyTargetExerciseIndex(new ExerciseNameNormalizer(), $exercises);
    }
}
