<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ProfileSharing\WorkoutCopy;

use App\Entity\Exercise;
use App\Enum\Entity\ExerciceMuscle\MuscleTypeEnum;
use App\Enum\Entity\Exercise\MeasurementType;
use App\Enum\ProfileSharing\ExerciseCopyActionEnum;
use App\Repository\ExerciseRepository;
use App\Service\Exercise\ExerciseNameNormalizer;
use App\Service\ProfileSharing\WorkoutCopy\CopiedExerciseNameFormatter;
use App\Service\ProfileSharing\WorkoutCopy\ExerciseCloner;
use App\Service\ProfileSharing\WorkoutCopy\WorkoutCopyPlanner;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class WorkoutCopyPlannerTest extends TestCase
{
    use BuildsWorkoutCopyEntitiesTrait;

    public function testReusesAPublicExercise(): void
    {
        $bench = $this->publicExercise();
        $workout = $this->workout($this->user('friend'), [$bench]);

        $decision = $this->planner([])->plan($workout, $this->user())->decisionFor($bench);

        self::assertSame(ExerciseCopyActionEnum::REUSE, $decision->action);
        self::assertSame($bench, $decision->target);
    }

    public function testCreatesACustomExerciseUnderItsOwnNameWhenTheViewerHasNoneOfThatName(): void
    {
        $friend = $this->user('friend');
        $viewer = $this->user();
        $hipThrust = $this->customExercise($friend, 'Hip thrust');
        $this->addMuscle($hipThrust, 'muscle.glutes', MuscleTypeEnum::PRIMARY);

        $decision = $this->planner([])->plan($this->workout($friend, [$hipThrust]), $viewer)->decisionFor($hipThrust);

        self::assertSame(ExerciseCopyActionEnum::CREATE, $decision->action);
        self::assertNotSame($hipThrust, $decision->target);
        self::assertNull($decision->target->id);
        self::assertSame('Hip thrust', $decision->target->name);
        self::assertSame($viewer, $decision->target->owner);
        self::assertCount(1, $decision->target->exerciseMuscles);
    }

    public function testReusesTheExerciseOfTheViewerWithTheSameNameAndMeasurementType(): void
    {
        $friend = $this->user('friend');
        $viewer = $this->user();
        $friendHipThrust = $this->customExercise($friend, 'Hip thrust');
        $viewerHipThrust = $this->customExercise($viewer, 'HIP THRUST');

        $decision = $this->planner([$viewerHipThrust])
            ->plan($this->workout($friend, [$friendHipThrust]), $viewer)
            ->decisionFor($friendHipThrust);

        self::assertSame(ExerciseCopyActionEnum::REUSE, $decision->action);
        self::assertSame($viewerHipThrust, $decision->target);
    }

    public function testRestoresTheArchivedExerciseOfTheViewerWithTheSameNameAndMeasurementType(): void
    {
        $friend = $this->user('friend');
        $viewer = $this->user();
        $friendHipThrust = $this->customExercise($friend, 'Hip thrust');
        $archivedHipThrust = $this->customExercise($viewer, 'Hip thrust', archived: true);

        $decision = $this->planner([$archivedHipThrust])
            ->plan($this->workout($friend, [$friendHipThrust]), $viewer)
            ->decisionFor($friendHipThrust);

        self::assertSame(ExerciseCopyActionEnum::RESTORE, $decision->action);
        self::assertSame($archivedHipThrust, $decision->target);
    }

    public function testCreatesASuffixedCopyWhenTheViewerHasThatNameForAnotherMeasurementType(): void
    {
        $friend = $this->user('user1234');
        $viewer = $this->user();
        $friendPlank = $this->customExercise($friend, 'Gainage', MeasurementType::WEIGHT_REPS);
        $viewerPlank = $this->customExercise($viewer, 'Gainage', MeasurementType::TIME);

        $decision = $this->planner([$viewerPlank])
            ->plan($this->workout($friend, [$friendPlank]), $viewer)
            ->decisionFor($friendPlank);

        self::assertSame(ExerciseCopyActionEnum::CREATE, $decision->action);
        self::assertSame('Gainage (Copie de user1234)', $decision->target->name);
        self::assertSame(MeasurementType::WEIGHT_REPS, $decision->target->measurementType);
    }

    public function testCreatesASuffixedCopyWhenOnlyAnArchivedExerciseOfAnotherMeasurementTypeHasThatName(): void
    {
        $friend = $this->user('user1234');
        $viewer = $this->user();
        $friendPlank = $this->customExercise($friend, 'Gainage', MeasurementType::WEIGHT_REPS);
        $archivedPlank = $this->customExercise($viewer, 'Gainage', MeasurementType::TIME, archived: true);

        $decision = $this->planner([$archivedPlank])
            ->plan($this->workout($friend, [$friendPlank]), $viewer)
            ->decisionFor($friendPlank);

        self::assertSame(ExerciseCopyActionEnum::CREATE, $decision->action);
        self::assertSame('Gainage (Copie de user1234)', $decision->target->name);
    }

    public function testReusesASuffixedCopyMadeDuringAnEarlierCopy(): void
    {
        $friend = $this->user('user1234');
        $viewer = $this->user();
        $friendPlank = $this->customExercise($friend, 'Gainage', MeasurementType::WEIGHT_REPS);
        $viewerPlank = $this->customExercise($viewer, 'Gainage', MeasurementType::TIME);
        $earlierCopy = $this->customExercise($viewer, 'Gainage (Copie de user1234)', MeasurementType::WEIGHT_REPS);

        $decision = $this->planner([$viewerPlank, $earlierCopy])
            ->plan($this->workout($friend, [$friendPlank]), $viewer)
            ->decisionFor($friendPlank);

        self::assertSame(ExerciseCopyActionEnum::REUSE, $decision->action);
        self::assertSame($earlierCopy, $decision->target);
    }

    public function testRestoresAnArchivedSuffixedCopy(): void
    {
        $friend = $this->user('user1234');
        $viewer = $this->user();
        $friendPlank = $this->customExercise($friend, 'Gainage', MeasurementType::WEIGHT_REPS);
        $viewerPlank = $this->customExercise($viewer, 'Gainage', MeasurementType::TIME);
        $archivedCopy = $this->customExercise($viewer, 'Gainage (Copie de user1234)', archived: true);

        $decision = $this->planner([$viewerPlank, $archivedCopy])
            ->plan($this->workout($friend, [$friendPlank]), $viewer)
            ->decisionFor($friendPlank);

        self::assertSame(ExerciseCopyActionEnum::RESTORE, $decision->action);
        self::assertSame($archivedCopy, $decision->target);
    }

    public function testPlansASingleCreationForAnExerciseRepeatedInTheWorkout(): void
    {
        $friend = $this->user('friend');
        $hipThrust = $this->customExercise($friend, 'Hip thrust');

        $plan = $this->planner([])->plan($this->workout($friend, [$hipThrust, $this->publicExercise(), $hipThrust]), $this->user());

        self::assertCount(1, $plan->exercisesToCreate());
    }

    public function testSuffixesTheSecondOfTwoFriendExercisesSharingANameButNotAMeasurementType(): void
    {
        $friend = $this->user('user1234');
        $weightedPlank = $this->customExercise($friend, 'Gainage', MeasurementType::WEIGHT_REPS);
        $timedPlank = $this->customExercise($friend, 'Gainage', MeasurementType::TIME);

        $plan = $this->planner([])->plan($this->workout($friend, [$weightedPlank, $timedPlank]), $this->user());

        self::assertSame('Gainage', $plan->decisionFor($weightedPlank)->target->name);
        self::assertSame('Gainage (Copie de user1234)', $plan->decisionFor($timedPlank)->target->name);
    }

    public function testLooksUpTheViewerExercisesByTheNormalizedNamesAndSuffixedNamesOfTheCustomExercises(): void
    {
        $friend = $this->user('user1234');
        $viewer = $this->user();
        $repository = $this->createMock(ExerciseRepository::class);
        $repository->expects(self::once())
            ->method('findCustomByOwnerAndNormalizedNames')
            ->with($viewer, ['hip thrust', 'hip thrust (copie de user1234)'])
            ->willReturn([]);

        $this->plannerWith($repository)->plan($this->workout($friend, [$this->customExercise($friend, 'Hip Thrust'), $this->publicExercise()]), $viewer);
    }

    public function testReusesAnExerciseOfTheViewerWithoutLookingItUp(): void
    {
        $viewer = $this->user();
        $ownExercise = $this->customExercise($viewer, 'Hip thrust');

        $decision = $this->planner([])->plan($this->workout($this->user('friend'), [$ownExercise]), $viewer)->decisionFor($ownExercise);

        self::assertSame(ExerciseCopyActionEnum::REUSE, $decision->action);
        self::assertSame($ownExercise, $decision->target);
    }

    /**
     * @param list<Exercise> $viewerExercises renvoyés par le repository, quels que soient les noms demandés
     */
    private function planner(array $viewerExercises): WorkoutCopyPlanner
    {
        $repository = $this->createStub(ExerciseRepository::class);
        $repository->method('findCustomByOwnerAndNormalizedNames')->willReturn($viewerExercises);

        return $this->plannerWith($repository);
    }

    private function plannerWith(ExerciseRepository $repository): WorkoutCopyPlanner
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            static fn (string $id, array $parameters): string => \sprintf('%s (Copie de %s)', $parameters['name'], $parameters['nickname']),
        );

        return new WorkoutCopyPlanner(
            $repository,
            new ExerciseNameNormalizer(),
            new CopiedExerciseNameFormatter($translator),
            new ExerciseCloner(),
        );
    }
}
