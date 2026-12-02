<?php

declare(strict_types=1);

namespace App\Service\WorkoutPartnership;

/**
 * « Séance faite avec {alias} », prête à afficher. `dashboardUrl` n'est renseigné que si celui
 * qui regarde peut ouvrir le tableau de bord du partenaire : sinon, l'alias reste un simple texte.
 */
final readonly class WorkoutPartnerMention
{
    public function __construct(
        public string $partnershipId,
        public string $alias,
        public ?string $dashboardUrl = null,
    ) {
    }
}
