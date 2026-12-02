<?php

declare(strict_types=1);

namespace App\Tests\Functional\Email;

use App\Enum\Translations\LocaleAllowedEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * Rendu réel de l'email dans chaque langue : une variable ICU mal écrite s'afficherait telle
 * quelle (`{nickname}`) sans faire échouer le test unitaire du notifier, qui double l'envoi.
 */
final class WorkoutPartnershipRequestEmailTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        foreach (LocaleAllowedEnum::cases() as $locale) {
            yield $locale->value => [$locale->value];
        }
    }

    #[DataProvider('locales')]
    public function testRendersTheRequesterAliasAndEveryPlaceholder(string $locale): void
    {
        self::bootKernel();
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');

        $html = $twig->render('emails/workout_partnership_request.html.twig', [
            'requesterNickname' => 'MaxPower',
            'performedAt' => new \DateTimeImmutable('2026-12-02 18:00:00'),
            'partnershipId' => '01938a6e-0000-7000-8000-000000000000',
            'locale' => $locale,
        ]);

        self::assertStringContainsString('MaxPower', $html);
        self::assertStringContainsString('2026', $html);
        self::assertStringNotContainsString('{nickname}', $html);
        self::assertStringNotContainsString('{date}', $html);
        self::assertStringNotContainsString('workout_partnership.email', $html);
        self::assertStringContainsString('seance-a-deux=01938a6e-0000-7000-8000-000000000000#seances-a-confirmer', $html);
    }
}
