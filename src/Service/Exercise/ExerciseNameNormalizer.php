<?php

declare(strict_types=1);

namespace App\Service\Exercise;

/**
 * Forme de comparaison d'un nom d'exercice : deux noms qui ne diffèrent que par la casse ou des
 * espaces autour désignent le même exercice pour l'utilisateur.
 */
final readonly class ExerciseNameNormalizer
{
    public function normalize(string $name): string
    {
        return mb_strtolower(trim($name));
    }
}
