<?php

declare(strict_types=1);

namespace App\Service\WorkoutPartnership;

use App\Exception\WorkoutPartnership\WorkoutPartnershipException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Traduit un refus des services de séance à deux en message affichable, dans la langue de la
 * requête. La clé se déduit de la valeur de `WorkoutPartnershipFailureReasonEnum`.
 */
final readonly class WorkoutPartnershipFailureMessageResolver
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    public function forFailure(WorkoutPartnershipException $exception): string
    {
        return $this->translator->trans('workout_partnership.error.' . $exception->reason->value, [], 'navigation');
    }
}
