<?php

declare(strict_types=1);

namespace App\Enum\Entity\WorkoutPartnership;

/**
 * Une demande annulée n'a pas de statut : sa ligne est supprimée. Refusée ou retirée, elle reste,
 * et c'est elle qui empêche de redemander pour la même séance.
 */
enum WorkoutPartnershipStatusEnum: string
{
    case PENDING = 'pending';
    case CONFIRMED = 'confirmed';
    case DECLINED = 'declined';
    case WITHDRAWN = 'withdrawn';
}
