<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ProfileSharing\WorkoutCopy;

use App\Entity\Exercise;
use App\Entity\User;
use App\Entity\Workout;
use App\Enum\Entity\Exercise\MeasurementType;
use App\Enum\Entity\User\UnitOfMeasureEnum;
use App\Service\ProfileSharing\WorkoutCopy\ExerciseCopyDecision;
use App\Service\ProfileSharing\WorkoutCopy\WorkoutCopyDraftBuilder;
use App\Service\ProfileSharing\WorkoutCopy\WorkoutCopyPlan;
use App\Service\Utils\WeightConverterService;
use App\Service\Workout\Draft\WorkoutDraftExercise;
use PHPUnit\Framework\TestCase;

final class WorkoutCopyDraftBuilderTest extends TestCase
{
    use BuildsWorkoutCopyEntitiesTrait;

    public function testCopiesEveryExerciseAndSetInPositionOrderWithoutThePrefillMention(): void
    {
        $friend = $this->user('friend');
        $squat = $this->publicExercise('exercise.squat');
        $bench = $this->publicExercise();
        $workout = $this->workout($friend, []);
        $benchEntry = $this->addWorkoutExercise($workout, $bench, 1);
        $squatEntry = $this->addWorkoutExercise($workout, $squat, 0);
        $this->addSet($squatEntry, 1, 105.0, 5);
        $this->addSet($squatEntry, 0, 100.0, 5);
        $this->addSet($benchEntry, 0, 80.0, 8);

        $draft = $this->build($workout, $this->user(), [$squat, $bench]);

        self::assertCount(2, $draft);
        self::assertSame((string) $squat->id, $draft[0]->exerciseId);
        self::assertFalse($draft[0]->prefilled);
        self::assertSame([
            [
                'weight' => 100.0,
                'reps' => 5,
                'duration' => null,
                'distance' => null,
            ],
            [
                'weight' => 105.0,
                'reps' => 5,
                'duration' => null,
                'distance' => null,
            ],
        ], $draft[0]->sets);
        self::assertSame((string) $bench->id, $draft[1]->exerciseId);
    }

    public function testConvertsTheWeightsIntoTheUnitOfTheViewer(): void
    {
        $bench = $this->publicExercise();
        $workout = $this->workout($this->user('friend'), []);
        $this->addSet($this->addWorkoutExercise($workout, $bench, 0), 0, 90.72, 5);
        $viewer = $this->user();
        $viewer->unitOfMeasure = UnitOfMeasureEnum::LBS;

        $draft = $this->build($workout, $viewer, [$bench]);

        self::assertSame(200.0, $draft[0]->sets[0]['weight']);
    }

    public function testCopiesDurationsAndDistances(): void
    {
        $friend = $this->user('friend');
        $plank = $this->customExercise($friend, 'Gainage', MeasurementType::TIME);
        $run = $this->customExercise($friend, 'Course', MeasurementType::DISTANCE);
        $workout = $this->workout($friend, []);
        $this->addSet($this->addWorkoutExercise($workout, $plank, 0), 0, duration: 60);
        $this->addSet($this->addWorkoutExercise($workout, $run, 1), 0, weight: 10.0, distance: 400);

        $draft = $this->build($workout, $this->user(), [$plank, $run]);

        self::assertSame(60, $draft[0]->sets[0]['duration']);
        self::assertSame(400, $draft[1]->sets[0]['distance']);
        self::assertSame(10.0, $draft[1]->sets[0]['weight']);
    }

    public function testPointsAtTheExerciseOfTheViewerRatherThanTheOneOfTheFriend(): void
    {
        $friend = $this->user('friend');
        $viewer = $this->user();
        $friendHipThrust = $this->customExercise($friend, 'Hip thrust');
        $viewerHipThrust = $this->customExercise($viewer, 'Hip thrust');
        $workout = $this->workout($friend, [$friendHipThrust]);
        $plan = new WorkoutCopyPlan($workout, $viewer, [ExerciseCopyDecision::forExisting($friendHipThrust, $viewerHipThrust)]);

        $draft = new WorkoutCopyDraftBuilder(new WeightConverterService())->build($plan);

        self::assertSame((string) $viewerHipThrust->id, $draft[0]->exerciseId);
    }

    public function testKeepsAnExerciseWithoutSetsAsAnEmptyCard(): void
    {
        $bench = $this->publicExercise();

        $draft = $this->build($this->workout($this->user('friend'), [$bench]), $this->user(), [$bench]);

        self::assertSame([], $draft[0]->sets);
    }

    public function testRejectsATargetExerciseThatWasNotSavedYet(): void
    {
        $friend = $this->user('friend');
        $viewer = $this->user();
        $source = $this->customExercise($friend, 'Hip thrust');
        $unsaved = $this->customExercise($viewer, 'Hip thrust');
        $unsaved->id = null;
        $plan = new WorkoutCopyPlan($this->workout($friend, [$source]), $viewer, [ExerciseCopyDecision::forCreation($source, $unsaved)]);

        $this->expectException(\LogicException::class);

        new WorkoutCopyDraftBuilder(new WeightConverterService())->build($plan);
    }

    /**
     * @param list<Exercise> $availableExercises repris tels quels (exercices publics ou déjà à l'utilisateur)
     * @return list<WorkoutDraftExercise>
     */
    private function build(Workout $workout, User $viewer, array $availableExercises): array
    {
        $decisions = array_map(
            static fn (Exercise $exercise): ExerciseCopyDecision => ExerciseCopyDecision::forExisting($exercise, $exercise),
            $availableExercises,
        );

        return new WorkoutCopyDraftBuilder(new WeightConverterService())->build(new WorkoutCopyPlan($workout, $viewer, $decisions));
    }
}
