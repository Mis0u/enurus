<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Exercise;

use App\Service\Exercise\ExerciseNameNormalizer;
use PHPUnit\Framework\TestCase;

final class ExerciseNameNormalizerTest extends TestCase
{
    public function testIgnoresCaseAndSurroundingSpaces(): void
    {
        self::assertSame('hip thrust', new ExerciseNameNormalizer()->normalize('  Hip THRUST '));
    }

    public function testLowersAccentedLetters(): void
    {
        self::assertSame('élévations latérales', new ExerciseNameNormalizer()->normalize('ÉLÉVATIONS Latérales'));
    }
}
