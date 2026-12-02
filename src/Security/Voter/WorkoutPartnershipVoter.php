<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\WorkoutPartnership;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Qui peut agir sur une séance à deux. L'état de la demande (encore en attente ? déjà
 * confirmée ?) n'est pas vérifié ici mais par `WorkoutPartnershipResponseService`.
 *
 * @extends Voter<string, WorkoutPartnership>
 */
final class WorkoutPartnershipVoter extends Voter
{
    use ResolvesAuthenticatedUserTrait;

    /**
     * Relier une séance, reprendre la séance ou refuser : réservé au partenaire désigné.
     */
    public const string RESPOND = 'WORKOUT_PARTNERSHIP_RESPOND';

    /**
     * Annuler sa demande encore sans réponse : réservé au demandeur.
     */
    public const string CANCEL = 'WORKOUT_PARTNERSHIP_CANCEL';

    /**
     * Retirer une mention confirmée : chacune des deux parties peut le faire.
     */
    public const string WITHDRAW = 'WORKOUT_PARTNERSHIP_WITHDRAW';

    private const array SUPPORTED_ATTRIBUTES = [self::RESPOND, self::CANCEL, self::WITHDRAW];

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, self::SUPPORTED_ATTRIBUTES, true) && $subject instanceof WorkoutPartnership;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $this->resolveUser($token);

        if (null === $user) {
            return false;
        }

        return match ($attribute) {
            self::RESPOND => $subject->partner === $user,
            self::CANCEL => $subject->requester === $user,
            self::WITHDRAW => $subject->involves($user),
            default => false,
        };
    }
}
