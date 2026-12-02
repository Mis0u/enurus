<?php

declare(strict_types=1);

namespace App\Service\WorkoutPartnership;

use App\Entity\User;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;

/**
 * Ce que le formulaire d'édition d'une séance peut faire du partenaire : le choisir encore
 * (`partnerEditable`, avec `currentPartner` pré-sélectionné) ou seulement l'afficher
 * (`counterpartAlias` + `status`), et si la date peut encore changer.
 */
final readonly class WorkoutPartnershipEditState
{
    public function __construct(
        public bool $partnerEditable,
        public bool $dateLocked,
        public ?User $currentPartner = null,
        public ?WorkoutPartnershipStatusEnum $status = null,
        public ?string $counterpartAlias = null,
    ) {
    }
}
