<?php

declare(strict_types=1);

namespace App\Service\ProfileSharing\WorkoutCopy;

use App\Entity\Exercise;
use App\Enum\Entity\Exercise\MeasurementType;
use App\Service\Exercise\ExerciseNameNormalizer;

/**
 * Exercices personnalisés de celui qui copie, retrouvés par nom (casse ignorée), complétés au fil
 * du plan par les copies prévues : deux exercices de la séance ne peuvent pas prévoir deux
 * créations du même nom.
 */
final class CopyTargetExerciseIndex
{
    /**
     * @var array<string, list<Exercise>>
     */
    private array $exercisesByName = [];

    /**
     * @param iterable<Exercise> $exercises
     */
    public function __construct(
        private readonly ExerciseNameNormalizer $normalizer,
        iterable $exercises,
    ) {
        foreach ($exercises as $exercise) {
            $this->add($exercise);
        }
    }

    public function add(Exercise $exercise): void
    {
        $this->exercisesByName[$this->normalizer->normalize($exercise->name)][] = $exercise;
    }

    public function hasName(string $name): bool
    {
        return [] !== $this->exercisesNamed($name);
    }

    /**
     * Un exercice actif passe avant un exercice archivé du même nom : c'est lui que l'utilisateur
     * utilise aujourd'hui.
     */
    public function findMatching(string $name, MeasurementType $measurementType): ?Exercise
    {
        $matching = array_filter(
            $this->exercisesNamed($name),
            static fn (Exercise $exercise): bool => $exercise->measurementType === $measurementType,
        );
        usort($matching, static fn (Exercise $first, Exercise $second): int => $first->archived <=> $second->archived);

        return $matching[0] ?? null;
    }

    /**
     * @return list<Exercise>
     */
    private function exercisesNamed(string $name): array
    {
        return $this->exercisesByName[$this->normalizer->normalize($name)] ?? [];
    }
}
