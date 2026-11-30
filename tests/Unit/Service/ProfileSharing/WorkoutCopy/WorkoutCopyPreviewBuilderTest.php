<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ProfileSharing\WorkoutCopy;

use App\Entity\User;
use App\Enum\Entity\ExerciceMuscle\MuscleTypeEnum;
use App\Service\Exercise\ExerciseNameTranslator;
use App\Service\ProfileSharing\WorkoutCopy\ExerciseCopyDecision;
use App\Service\ProfileSharing\WorkoutCopy\WorkoutCopyPlan;
use App\Service\ProfileSharing\WorkoutCopy\WorkoutCopyPreviewBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class WorkoutCopyPreviewBuilderTest extends TestCase
{
    use BuildsWorkoutCopyEntitiesTrait;

    public function testDescribesTheExercisesToCreateWithTheirMusclesInBodyOrder(): void
    {
        $friend = $this->user('friend');
        $viewer = $this->user();
        $source = $this->customExercise($friend, 'Hip thrust');
        $clone = $this->customExercise($viewer, 'Hip thrust');
        $this->addMuscle($clone, 'name.hamstrings', MuscleTypeEnum::SECONDARY)->position = 17;
        $this->addMuscle($clone, 'name.quads', MuscleTypeEnum::PRIMARY)->position = 16;
        $this->addMuscle($clone, 'name.glutes', MuscleTypeEnum::PRIMARY)->position = 15;

        $preview = $this->builder()->build($this->plan($viewer, [ExerciseCopyDecision::forCreation($source, $clone)]));

        self::assertSame([[
            'name' => 'Hip thrust',
            'primaryMuscles' => ['name.glutes', 'name.quads'],
            'secondaryMuscles' => ['name.hamstrings'],
        ]], $preview['created']);
        self::assertSame([], $preview['restored']);
    }

    public function testDescribesTheExercisesToRestore(): void
    {
        $viewer = $this->user();
        $archived = $this->customExercise($viewer, 'Squat bulgare', archived: true);

        $preview = $this->builder()->build($this->plan($viewer, [
            ExerciseCopyDecision::forExisting($this->customExercise($this->user('friend'), 'Squat bulgare'), $archived),
        ]));

        self::assertSame('Squat bulgare', $preview['restored'][0]['name']);
        self::assertSame([], $preview['created']);
    }

    public function testListsTheTranslatedNamesOfTheExercisesRequiringABodyweight(): void
    {
        $viewer = $this->user(bodyweightKg: null);
        $dips = $this->publicExercise('dips_chest.name');
        $dips->bodyweightPercent = 75.0;

        $preview = $this->builder()->build($this->plan($viewer, [ExerciseCopyDecision::forExisting($dips, $dips)]));

        self::assertSame(['Dips (traduit)'], $preview['bodyweightExerciseNames']);
    }

    public function testDescribesNothingWhenTheCopyChangesNothing(): void
    {
        $bench = $this->publicExercise();

        $preview = $this->builder()->build($this->plan($this->user(), [ExerciseCopyDecision::forExisting($bench, $bench)]));

        self::assertSame([
            'created' => [],
            'restored' => [],
            'bodyweightExerciseNames' => [],
        ], $preview);
    }

    /**
     * @param list<ExerciseCopyDecision> $decisions
     */
    private function plan(User $viewer, array $decisions): WorkoutCopyPlan
    {
        return new WorkoutCopyPlan($this->workout($this->user('friend'), []), $viewer, $decisions);
    }

    private function builder(): WorkoutCopyPreviewBuilder
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturn('Dips (traduit)');

        return new WorkoutCopyPreviewBuilder(new ExerciseNameTranslator($translator));
    }
}
