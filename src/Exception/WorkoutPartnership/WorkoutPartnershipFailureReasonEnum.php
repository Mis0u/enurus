<?php

declare(strict_types=1);

namespace App\Exception\WorkoutPartnership;

/**
 * Les valeurs serviront de suffixe aux clés de traduction des messages d'erreur affichés à
 * l'utilisateur — ne jamais les renommer sans migrer les 8 fichiers de langue.
 */
enum WorkoutPartnershipFailureReasonEnum: string
{
    case SELF_REQUEST = 'self_request';
    case NOT_CONNECTED = 'not_connected';
    case WORKOUT_ALREADY_LINKED = 'workout_already_linked';
    case PARTNERSHIP_LOCKED = 'partnership_locked';
    case NOT_PARTNER_WORKOUT = 'not_partner_workout';
    case DIFFERENT_DAY = 'different_day';
    case INVALID_TRANSITION = 'invalid_transition';
}
