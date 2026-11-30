<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ProfileSharing\WorkoutCopy;

use App\Entity\Exercise;
use App\Service\ProfileSharing\WorkoutCopy\CopiedExerciseNameFormatter;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class CopiedExerciseNameFormatterTest extends TestCase
{
    use BuildsWorkoutCopyEntitiesTrait;

    public function testAddsTheNicknameOfTheOwnerInTheLanguageOfTheViewer(): void
    {
        $friend = $this->user('user1234');
        $viewer = $this->user();
        $viewer->locale = 'de';
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->expects(self::atLeastOnce())
            ->method('trans')
            ->with('profile_connection.workout.copy.exercise_name', self::anything(), 'navigation', 'de')
            ->willReturnCallback($this->frenchSuffix(...));

        $name = new CopiedExerciseNameFormatter($translator)->format($this->customExercise($friend, 'Hip thrust'), $viewer);

        self::assertSame('Hip thrust (Copie de user1234)', $name);
    }

    public function testShortensTheNameSoThatTheSuffixAlwaysFits(): void
    {
        $friend = $this->user('user1234');
        $longName = str_repeat('a', Exercise::NAME_MAX_LENGTH);

        $name = $this->formatter()->format($this->customExercise($friend, $longName), $this->user());

        self::assertSame(Exercise::NAME_MAX_LENGTH, mb_strlen($name));
        self::assertStringEndsWith('a (Copie de user1234)', $name);
    }

    public function testNeverEndsTheShortenedNameWithASpace(): void
    {
        $friend = $this->user('user1234');
        $suffixLength = mb_strlen(' (Copie de user1234)');
        $longName = str_repeat('a', Exercise::NAME_MAX_LENGTH - $suffixLength - 1) . ' bbbb';

        $name = $this->formatter()->format($this->customExercise($friend, $longName), $this->user());

        self::assertStringEndsWith('a (Copie de user1234)', $name);
    }

    public function testRejectsAnExerciseWithoutOwner(): void
    {
        $this->expectException(\LogicException::class);

        $this->formatter()->format($this->publicExercise(), $this->user());
    }

    private function formatter(): CopiedExerciseNameFormatter
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback($this->frenchSuffix(...));

        return new CopiedExerciseNameFormatter($translator);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function frenchSuffix(string $id, array $parameters): string
    {
        return \sprintf('%s (Copie de %s)', $parameters['name'], $parameters['nickname']);
    }
}
