<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\WorkoutPartnership;

use App\Exception\WorkoutPartnership\WorkoutPartnershipException;
use App\Exception\WorkoutPartnership\WorkoutPartnershipFailureReasonEnum;
use App\Service\WorkoutPartnership\WorkoutPartnershipFailureMessageResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class WorkoutPartnershipFailureMessageResolverTest extends TestCase
{
    public function testTranslatesTheReasonInTheNavigationDomain(): void
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->expects(self::once())
            ->method('trans')
            ->with('workout_partnership.error.different_day', [], 'navigation')
            ->willReturn('Les deux séances doivent être du même jour.');

        $message = new WorkoutPartnershipFailureMessageResolver($translator)
            ->forFailure(new WorkoutPartnershipException(WorkoutPartnershipFailureReasonEnum::DIFFERENT_DAY));

        self::assertSame('Les deux séances doivent être du même jour.', $message);
    }
}
