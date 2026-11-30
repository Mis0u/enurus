<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ProfileSharing\WorkoutCopy;

use App\Entity\User;
use App\Service\ProfileSharing\WorkoutCopy\ExerciseCopyDecision;
use App\Service\ProfileSharing\WorkoutCopy\WorkoutCopyPlan;
use PHPUnit\Framework\TestCase;

final class WorkoutCopyPlanTest extends TestCase
{
    use BuildsWorkoutCopyEntitiesTrait;

    public function testListsTheExercisesToCreateAndToRestoreOnceEach(): void
    {
        $friend = $this->user('friend');
        $viewer = $this->user();
        $created = $this->customExercise($viewer, 'Hip thrust');
        $archived = $this->customExercise($viewer, 'Squat bulgare', archived: true);
        $firstSource = $this->customExercise($friend, 'Hip thrust');
        $secondSource = $this->customExercise($friend, 'hip thrust');
        $restoredSource = $this->customExercise($friend, 'Squat bulgare');

        $plan = $this->plan($viewer, [
            ExerciseCopyDecision::forCreation($firstSource, $created),
            ExerciseCopyDecision::forExisting($secondSource, $created),
            ExerciseCopyDecision::forExisting($restoredSource, $archived),
            ExerciseCopyDecision::forExisting($this->publicExercise(), $this->publicExercise()),
        ]);

        self::assertSame([$created], $plan->exercisesToCreate());
        self::assertSame([$archived], $plan->exercisesToRestore());
        self::assertTrue($plan->requiresConfirmation());
    }

    public function testRequiresNoConfirmationWhenEveryExerciseIsAlreadyAvailable(): void
    {
        $bench = $this->publicExercise();

        $plan = $this->plan($this->user(), [ExerciseCopyDecision::forExisting($bench, $bench)]);

        self::assertSame([], $plan->exercisesToCreate());
        self::assertSame([], $plan->exercisesToRestore());
        self::assertFalse($plan->requiresConfirmation());
    }

    public function testIsBlockedByBodyweightTargetsWhenTheViewerHasNoBodyweight(): void
    {
        $viewer = $this->user(bodyweightKg: null);
        $pushUps = $this->publicExercise('exercise.push_ups');
        $pushUps->bodyweightPercent = 70.0;
        $bench = $this->publicExercise();

        $plan = $this->plan($viewer, [
            ExerciseCopyDecision::forExisting($pushUps, $pushUps),
            ExerciseCopyDecision::forExisting($bench, $bench),
        ]);

        self::assertTrue($plan->isBlockedByMissingBodyweight());
        self::assertSame([$pushUps], $plan->exercisesRequiringBodyweight());
    }

    public function testJudgesTheBodyweightOnTheTargetRatherThanOnTheSource(): void
    {
        $viewer = $this->user(bodyweightKg: null);
        $friendPushUps = $this->customExercise($this->user('friend'), 'Pompes');
        $friendPushUps->bodyweightPercent = 70.0;
        $viewerPushUps = $this->customExercise($viewer, 'Pompes');

        $plan = $this->plan($viewer, [ExerciseCopyDecision::forExisting($friendPushUps, $viewerPushUps)]);

        self::assertFalse($plan->isBlockedByMissingBodyweight());
    }

    public function testIsNeverBlockedWhenTheViewerHasABodyweight(): void
    {
        $pushUps = $this->publicExercise('exercise.push_ups');
        $pushUps->bodyweightPercent = 70.0;

        $plan = $this->plan($this->user(bodyweightKg: 80.0), [ExerciseCopyDecision::forExisting($pushUps, $pushUps)]);

        self::assertFalse($plan->isBlockedByMissingBodyweight());
        self::assertSame([], $plan->exercisesRequiringBodyweight());
    }

    public function testFindsTheDecisionOfASourceExercise(): void
    {
        $source = $this->customExercise($this->user('friend'), 'Hip thrust');
        $decision = ExerciseCopyDecision::forCreation($source, $this->customExercise($this->user(), 'Hip thrust'));

        self::assertSame($decision, $this->plan($this->user(), [$decision])->decisionFor($source));
    }

    public function testRejectsAnExerciseOutsideTheWorkout(): void
    {
        $this->expectException(\LogicException::class);

        $this->plan($this->user(), [])->decisionFor($this->publicExercise());
    }

    /**
     * @param list<ExerciseCopyDecision> $decisions
     */
    private function plan(User $viewer, array $decisions): WorkoutCopyPlan
    {
        return new WorkoutCopyPlan($this->workout($this->user('friend'), []), $viewer, $decisions);
    }
}
