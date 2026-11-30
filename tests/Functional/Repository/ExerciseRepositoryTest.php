<?php

declare(strict_types=1);

namespace App\Tests\Functional\Repository;

use App\Entity\Exercise;
use App\Entity\User;
use App\Repository\ExerciseRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ExerciseRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private ExerciseRepository $repository;

    protected function setUp(): void
    {
        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;
        /** @var ExerciseRepository $repository */
        $repository = static::getContainer()->get(ExerciseRepository::class);
        $this->repository = $repository;
    }

    public function testFindsTheCustomExercisesOfTheOwnerWhateverTheCaseOfTheirName(): void
    {
        $owner = $this->createUser('exercise-names-case@test.com');
        $hipThrust = $this->createExercise($owner, 'Hip THRUST');
        $this->createExercise($owner, 'Squat bulgare');

        $exercises = $this->repository->findCustomByOwnerAndNormalizedNames($owner, ['hip thrust']);

        self::assertSame([$hipThrust], $exercises);
    }

    public function testIncludesArchivedExercises(): void
    {
        $owner = $this->createUser('exercise-names-archived@test.com');
        $archived = $this->createExercise($owner, 'Hip thrust', archived: true);

        $exercises = $this->repository->findCustomByOwnerAndNormalizedNames($owner, ['hip thrust']);

        self::assertSame([$archived], $exercises);
    }

    public function testIgnoresTheExercisesOfOtherUsers(): void
    {
        $owner = $this->createUser('exercise-names-owner@test.com');
        $otherUser = $this->createUser('exercise-names-other@test.com');
        $this->createExercise($otherUser, 'Hip thrust');

        self::assertSame([], $this->repository->findCustomByOwnerAndNormalizedNames($owner, ['hip thrust']));
    }

    public function testMatchesAccentedNames(): void
    {
        $owner = $this->createUser('exercise-names-accents@test.com');
        $lateralRaises = $this->createExercise($owner, 'ÉLÉVATIONS latérales');

        $exercises = $this->repository->findCustomByOwnerAndNormalizedNames($owner, ['élévations latérales']);

        self::assertSame([$lateralRaises], $exercises);
    }

    public function testReturnsNothingForAnEmptyNameList(): void
    {
        $owner = $this->createUser('exercise-names-empty@test.com');
        $this->createExercise($owner, 'Hip thrust');

        self::assertSame([], $this->repository->findCustomByOwnerAndNormalizedNames($owner, []));
    }

    private function createUser(string $email): User
    {
        $user = new User();
        $user->email = $email;
        $user->password = 'hashed';
        $user->nickname = 'ExNames' . substr(uniqid(), -8);
        $user->lastLogin = new \DateTimeImmutable();
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function createExercise(User $owner, string $name, bool $archived = false): Exercise
    {
        $exercise = new Exercise();
        $exercise->name = $name;
        $exercise->owner = $owner;
        $exercise->archived = $archived;
        $this->em->persist($exercise);
        $this->em->flush();

        return $exercise;
    }
}
