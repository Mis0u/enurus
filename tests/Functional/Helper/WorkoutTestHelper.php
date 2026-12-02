<?php

declare(strict_types=1);

namespace App\Tests\Functional\Helper;

use App\Entity\Exercise;
use App\Entity\ExerciseSet;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use App\Enum\Entity\Exercise\MeasurementType;
use App\Repository\ExerciseRepository;
use App\Repository\UserRepository;
use App\Repository\WorkoutRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Request;

final class WorkoutTestHelper
{
    public static function getFirstWorkout(
        UserRepository $userRepository,
        WorkoutRepository $workoutRepository,
        string $email,
    ): Workout {
        $user = $userRepository->findOneBy([
            'email' => $email,
        ]);

        $workouts = $workoutRepository->findBy([
            'owner' => $user,
        ], [
            'id' => 'DESC',
        ]);

        if (! isset($workouts[0])) {
            throw new \LogicException(\sprintf('No workout found for user "%s".', $email));
        }

        return $workouts[0];
    }

    public static function getPublicExerciseId(ExerciseRepository $exerciseRepository): string
    {
        // Tri explicite : sans lui, PostgreSQL rend les lignes dans leur ordre physique, qui change
        // d'un chargement des fixtures à l'autre. Un exercice au poids de corps tiré au hasard
        // faisait rejeter la séance (comptes de test sans poids de corps) : tests instables.
        $exercise = $exerciseRepository->findOneBy([
            'isPublic' => true,
            'measurementType' => MeasurementType::WEIGHT_REPS,
            'bodyweightPercent' => null,
        ], [
            'name' => 'ASC',
        ]);

        if (! $exercise instanceof Exercise) {
            throw new \LogicException('No public exercise found in fixtures.');
        }

        return (string) $exercise->id;
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public static function submitWorkout(
        KernelBrowser $client,
        ExerciseRepository $exerciseRepository,
        array $overrides = [],
    ): void {
        $exerciseId = self::getPublicExerciseId($exerciseRepository);

        $crawler = $client->request(Request::METHOD_GET, '/fr/enregistre-seance');
        $csrfToken = $crawler->filter('input[name="workout[_token]"]')->attr('value');

        $data = array_replace_recursive([
            'workout' => [
                '_token' => $csrfToken,
                'performedAt' => new \DateTime('today')->format('Y-m-d'),
                'duration' => 60,
                'routine' => '',
                'workoutExercises' => [
                    0 => [
                        'exercise' => $exerciseId,
                        'position' => 0,
                        'exerciseSets' => [
                            0 => [
                                'weight' => 80,
                                'reps' => 10,
                                'position' => 0,
                            ],
                        ],
                    ],
                ],
            ],
        ], $overrides);

        $client->request(Request::METHOD_POST, '/fr/enregistre-seance', $data);
    }

    /**
     * Séance persistée directement (sans passer par le formulaire), à une date fixe — pour les
     * tests qui ont besoin d'un historique précis (dernière performance, etc.).
     *
     * @param list<array{float, int}> $weightRepsSets poids (kg) et reps, dans l'ordre des séries
     */
    public static function persistPastWorkout(
        EntityManagerInterface $em,
        User $user,
        Exercise $exercise,
        string $performedAt,
        array $weightRepsSets,
    ): Workout {
        $workout = new Workout();
        $workout->owner = $user;
        $workout->performedAt = new \DateTimeImmutable($performedAt);

        $workoutExercise = new WorkoutExercise();
        $workoutExercise->exercise = $exercise;
        $workoutExercise->position = 0;
        $workout->addWorkoutExercise($workoutExercise);

        foreach ($weightRepsSets as $position => [$weight, $reps]) {
            $set = new ExerciseSet();
            $set->position = $position;
            $set->weight = $weight;
            $set->reps = $reps;
            $workoutExercise->addExerciseSet($set);
        }

        $em->persist($workout);
        $em->flush();

        return $workout;
    }

    /**
     * Requête d'édition valide reprenant la séance telle quelle (exercices et séries compris :
     * absents, ils seraient supprimés).
     *
     * @return array{workout: array{_token: string, performedAt: non-empty-string, duration: int|null, workoutExercises: array<int, array{exercise: string, position: int, exerciseSets: array<int, array{weight: float, reps: int, position: int}>}>}}
     */
    public static function buildEditPayload(Workout $workout, string $csrfToken): array
    {
        $workoutExercises = [];

        foreach ($workout->workoutExercises->toArray() as $index => $workoutExercise) {
            $sets = [];
            foreach ($workoutExercise->exerciseSets->toArray() as $setIndex => $set) {
                $sets[$setIndex] = [
                    'weight' => $set->weight,
                    'reps' => $set->reps,
                    'position' => $setIndex,
                ];
            }
            $workoutExercises[$index] = [
                'exercise' => (string) $workoutExercise->exercise->id,
                'position' => $index,
                'exerciseSets' => $sets,
            ];
        }

        return [
            'workout' => [
                '_token' => $csrfToken,
                'performedAt' => $workout->performedAt->format('Y-m-d\TH:i'),
                'duration' => $workout->duration,
                'workoutExercises' => $workoutExercises,
            ],
        ];
    }
}
