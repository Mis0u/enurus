<?php

declare(strict_types=1);

namespace App\Tests\Functional\Service\ProfileSharing;

use App\Entity\Exercise;
use App\Entity\ExerciseMuscle;
use App\Entity\ExerciseSet;
use App\Entity\MuscleGroup;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use App\Enum\Entity\ExerciceMuscle\MuscleTypeEnum;
use App\Enum\Entity\Exercise\MeasurementType;
use App\Exception\ProfileSharing\WorkoutCopyRequiresBodyweightException;
use App\Repository\ExerciseRepository;
use App\Service\ProfileSharing\WorkoutCopy\WorkoutCopyService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WorkoutCopyServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private WorkoutCopyService $service;

    private ExerciseRepository $exerciseRepository;

    protected function setUp(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;
        /** @var ExerciseRepository $exerciseRepository */
        $exerciseRepository = static::getContainer()->get(ExerciseRepository::class);
        $this->exerciseRepository = $exerciseRepository;
        /** @var WorkoutCopyService $service */
        $service = static::getContainer()->get(WorkoutCopyService::class);
        $this->service = $service;
    }

    public function testAddsTheMissingCustomExerciseToTheLibraryOfTheViewer(): void
    {
        $friend = $this->createUser('copy-create-friend@test.com', 'copyfriend1');
        $viewer = $this->createUser('copy-create-viewer@test.com', 'copyviewer1');
        $hipThrust = $this->createExercise($friend, 'Hip thrust');
        $muscleGroup = $this->addMuscle($hipThrust, MuscleTypeEnum::PRIMARY);
        $workout = $this->createWorkout($friend, $hipThrust, [[100.0, 10]]);

        $draft = $this->service->copy($workout, $viewer);
        $this->em->clear();

        $copies = $this->exercisesOf($viewer);
        self::assertCount(1, $copies);
        self::assertSame('Hip thrust', $copies[0]->name);
        self::assertFalse($copies[0]->isPublic);
        $copiedMuscle = $copies[0]->exerciseMuscles->first() ?: throw new \LogicException('No muscle copied.');
        self::assertCount(1, $copies[0]->exerciseMuscles);
        self::assertEquals($muscleGroup->id, $copiedMuscle->muscleGroup->id);
        self::assertSame(MuscleTypeEnum::PRIMARY, $copiedMuscle->type);
        self::assertSame((string) $copies[0]->id, $draft[0]->exerciseId);
    }

    public function testRestoresTheArchivedExerciseOfTheViewer(): void
    {
        $friend = $this->createUser('copy-restore-friend@test.com', 'copyfriend2');
        $viewer = $this->createUser('copy-restore-viewer@test.com', 'copyviewer2');
        $archived = $this->createExercise($viewer, 'Hip thrust', archived: true);
        $workout = $this->createWorkout($friend, $this->createExercise($friend, 'Hip thrust'), [[100.0, 10]]);

        $draft = $this->service->copy($workout, $viewer);
        $this->em->clear();

        $restored = $this->exerciseRepository->find($archived->id);
        self::assertInstanceOf(Exercise::class, $restored);
        self::assertFalse($restored->archived);
        self::assertCount(1, $this->exercisesOf($viewer));
        self::assertSame((string) $archived->id, $draft[0]->exerciseId);
    }

    public function testReusesTheExerciseOfTheViewerWithoutCreatingAnything(): void
    {
        $friend = $this->createUser('copy-reuse-friend@test.com', 'copyfriend3');
        $viewer = $this->createUser('copy-reuse-viewer@test.com', 'copyviewer3');
        $viewerHipThrust = $this->createExercise($viewer, 'HIP THRUST');
        $workout = $this->createWorkout($friend, $this->createExercise($friend, 'Hip thrust'), [[100.0, 10]]);

        $draft = $this->service->copy($workout, $viewer);

        self::assertCount(1, $this->exercisesOf($viewer));
        self::assertSame((string) $viewerHipThrust->id, $draft[0]->exerciseId);
    }

    public function testNamesTheCopyAfterItsOwnerWhenTheNameIsTakenByAnotherMeasurementType(): void
    {
        $friend = $this->createUser('copy-suffix-friend@test.com', 'copyfriend6');
        $viewer = $this->createUser('copy-suffix-viewer@test.com', 'copyviewer6');
        $this->createExercise($viewer, 'Gainage', measurementType: MeasurementType::TIME);
        $workout = $this->createWorkout($friend, $this->createExercise($friend, 'Gainage'), [[10.0, 12]]);

        $this->service->copy($workout, $viewer);

        self::assertSame(['Gainage', 'Gainage (Copie de copyfriend6)'], array_map(
            static fn (Exercise $exercise): string => $exercise->name,
            array_values($this->exercisesOf($viewer)),
        ));
    }

    public function testCopiesTheSetsOfTheFriend(): void
    {
        $friend = $this->createUser('copy-sets-friend@test.com', 'copyfriend4');
        $viewer = $this->createUser('copy-sets-viewer@test.com', 'copyviewer4');
        $workout = $this->createWorkout($friend, $this->createExercise($friend, 'Hip thrust'), [[100.0, 10], [110.0, 8]]);

        $draft = $this->service->copy($workout, $viewer);

        self::assertSame([100.0, 110.0], array_column($draft[0]->sets, 'weight'));
        self::assertSame([10, 8], array_column($draft[0]->sets, 'reps'));
    }

    public function testWritesNothingWhenTheViewerHasNoBodyweightForABodyweightExercise(): void
    {
        $friend = $this->createUser('copy-bodyweight-friend@test.com', 'copyfriend5');
        $viewer = $this->createUser('copy-bodyweight-viewer@test.com', 'copyviewer5', bodyweightKg: null);
        $archived = $this->createExercise($viewer, 'Squat bulgare', archived: true);
        $pushUps = $this->createExercise($friend, 'Pompes');
        $pushUps->bodyweightPercent = 70.0;
        $workout = $this->createWorkout($friend, $pushUps, [[0.0, 20]]);
        $this->addWorkoutExercise($workout, $this->createExercise($friend, 'Squat bulgare'), 1);
        $this->em->flush();

        try {
            $this->service->copy($workout, $viewer);
            self::fail('The copy should have been refused.');
        } catch (WorkoutCopyRequiresBodyweightException $exception) {
            self::assertSame('Pompes', $exception->exercises[0]->name);
        }

        $this->em->clear();
        self::assertCount(1, $this->exercisesOf($viewer));
        self::assertTrue($this->exerciseRepository->find($archived->id)?->archived);
    }

    /**
     * @return array<int, Exercise>
     */
    private function exercisesOf(User $owner): array
    {
        return $this->exerciseRepository->findBy([
            'owner' => $owner->id,
        ], [
            'name' => 'ASC',
        ]);
    }

    private function createUser(string $email, string $nickname, ?float $bodyweightKg = 80.0): User
    {
        $user = new User();
        $user->email = $email;
        $user->password = 'hashed';
        $user->nickname = $nickname;
        $user->locale = 'fr';
        $user->bodyweightKg = $bodyweightKg;
        $user->lastLogin = new \DateTimeImmutable();
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function createExercise(
        User $owner,
        string $name,
        bool $archived = false,
        MeasurementType $measurementType = MeasurementType::WEIGHT_REPS,
    ): Exercise {
        $exercise = new Exercise();
        $exercise->name = $name;
        $exercise->owner = $owner;
        $exercise->archived = $archived;
        $exercise->measurementType = $measurementType;
        $this->em->persist($exercise);
        $this->em->flush();

        return $exercise;
    }

    private function addMuscle(Exercise $exercise, MuscleTypeEnum $type): MuscleGroup
    {
        $muscleGroup = $this->em->getRepository(MuscleGroup::class)->findOneBy([], [
            'position' => 'ASC',
        ])
            ?? throw new \LogicException('No muscle group seeded.');

        $exerciseMuscle = new ExerciseMuscle();
        $exerciseMuscle->exercise = $exercise;
        $exerciseMuscle->muscleGroup = $muscleGroup;
        $exerciseMuscle->type = $type;
        $exercise->exerciseMuscles->add($exerciseMuscle);
        $this->em->persist($exerciseMuscle);
        $this->em->flush();

        return $muscleGroup;
    }

    /**
     * @param list<array{float, int}> $weightRepsSets poids/reps par position
     */
    private function createWorkout(User $owner, Exercise $exercise, array $weightRepsSets): Workout
    {
        $workout = new Workout();
        $workout->owner = $owner;
        $workout->performedAt = new \DateTimeImmutable('2026-11-20 18:00');
        $workoutExercise = $this->addWorkoutExercise($workout, $exercise, 0);

        foreach ($weightRepsSets as $position => [$weight, $reps]) {
            $set = new ExerciseSet();
            $set->position = $position;
            $set->weight = $weight;
            $set->reps = $reps;
            $workoutExercise->addExerciseSet($set);
        }

        $this->em->persist($workout);
        $this->em->flush();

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
}
