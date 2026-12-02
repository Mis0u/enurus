<?php

declare(strict_types=1);

namespace App\Exception\WorkoutPartnership;

final class WorkoutPartnershipException extends \RuntimeException
{
    public function __construct(
        public readonly WorkoutPartnershipFailureReasonEnum $reason
    ) {
        parent::__construct($reason->value);
    }
}
