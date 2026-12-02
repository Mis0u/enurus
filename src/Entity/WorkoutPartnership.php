<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use App\Repository\WorkoutPartnershipRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\IdGenerator\UuidGenerator;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Séance faite à deux : le demandeur désigne une connexion sur sa séance, le partenaire confirme
 * en y reliant l'une des siennes. Une séance ne figure que dans une seule ligne, d'un côté ou de
 * l'autre (unicité des deux colonnes en base, cas croisé vérifié par les services).
 *
 * Tout est nullable et en `SET NULL` : une séance ou un compte supprimé laisse la mention chez
 * l'autre, avec le dernier alias connu. Pas de `TimestampTrait` : son `createdBy` sans `onDelete`
 * bloquerait la suppression du compte demandeur.
 */
#[ORM\Entity(repositoryClass: WorkoutPartnershipRepository::class)]
#[ORM\Table(name: 'workout_partnership')]
class WorkoutPartnership
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: UuidGenerator::class)]
    public ?Uuid $id = null {
        get {
            return $this->id;
        }
    }

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?User $requester {
        get {
            return $this->requester;
        }
        set(?User $requester) {
            $this->requester = $requester;
        }
    }

    #[ORM\OneToOne(targetEntity: Workout::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?Workout $requesterWorkout {
        get {
            return $this->requesterWorkout;
        }
        set(?Workout $requesterWorkout) {
            $this->requesterWorkout = $requesterWorkout;
        }
    }

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?User $partner {
        get {
            return $this->partner;
        }
        set(?User $partner) {
            $this->partner = $partner;
        }
    }

    #[ORM\OneToOne(targetEntity: Workout::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?Workout $partnerWorkout = null {
        get {
            return $this->partnerWorkout;
        }
        set(?Workout $partnerWorkout) {
            $this->partnerWorkout = $partnerWorkout;
        }
    }

    /**
     * Dernier alias connu de chaque partie. L'affichage suit l'alias actuel tant que le compte
     * existe ; celui-ci ne sert qu'une fois le compte supprimé.
     */
    #[ORM\Column(length: User::NICKNAME_MAX_LENGTH)]
    public string $requesterAlias {
        get {
            return $this->requesterAlias;
        }
    }

    #[ORM\Column(length: User::NICKNAME_MAX_LENGTH)]
    public string $partnerAlias {
        get {
            return $this->partnerAlias;
        }
    }

    #[ORM\Column(type: Types::STRING, length: 20, enumType: WorkoutPartnershipStatusEnum::class)]
    public WorkoutPartnershipStatusEnum $status = WorkoutPartnershipStatusEnum::PENDING {
        get {
            return $this->status;
        }
        set(WorkoutPartnershipStatusEnum $status) {
            $this->status = $status;
        }
    }

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public \DateTimeImmutable $requestedAt {
        get {
            return $this->requestedAt;
        }
    }

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $respondedAt = null {
        get {
            return $this->respondedAt;
        }
        set(?\DateTimeImmutable $respondedAt) {
            $this->respondedAt = $respondedAt;
        }
    }

    public function __construct(Workout $requesterWorkout, User $partner, \DateTimeImmutable $requestedAt)
    {
        $this->requesterWorkout = $requesterWorkout;
        $this->requester = $requesterWorkout->owner;
        $this->partner = $partner;
        $this->requestedAt = $requestedAt;
        $this->requesterAlias = $requesterWorkout->owner->nickname;
        $this->partnerAlias = $partner->nickname;
    }

    public function involves(User $user): bool
    {
        return $this->requester === $user || $this->partner === $user;
    }

    public function concernsWorkout(Workout $workout): bool
    {
        return $this->requesterWorkout === $workout || $this->partnerWorkout === $workout;
    }

    /**
     * La partie de l'autre côté de cette séance : le partenaire pour la séance du demandeur, et
     * inversement ; null pour une séance étrangère à cette ligne.
     */
    public function counterpartOf(Workout $workout): ?User
    {
        return match ($workout) {
            $this->requesterWorkout => $this->partner,
            $this->partnerWorkout => $this->requester,
            default => null,
        };
    }

    /**
     * Alias de l'autre partie, vu depuis cette séance : l'alias actuel tant que son compte existe,
     * le dernier connu ensuite.
     */
    public function counterpartAliasOf(Workout $workout): string
    {
        return $this->requesterWorkout === $workout
            ? $this->partner->nickname ?? $this->partnerAlias
            : $this->currentRequesterAlias();
    }

    public function currentRequesterAlias(): string
    {
        return $this->requester->nickname ?? $this->requesterAlias;
    }

    public function refreshAliases(): void
    {
        $this->requesterAlias = $this->requester->nickname ?? $this->requesterAlias;
        $this->partnerAlias = $this->partner->nickname ?? $this->partnerAlias;
    }

    public function detachWorkout(Workout $workout): void
    {
        if ($this->requesterWorkout === $workout) {
            $this->requesterWorkout = null;
        }

        if ($this->partnerWorkout === $workout) {
            $this->partnerWorkout = null;
        }
    }

    /**
     * Compte supprimé : son alias est figé tel qu'il est à cet instant, puis son côté est libéré
     * (ses séances disparaissent avec lui).
     */
    public function detachUser(User $user): void
    {
        $this->refreshAliases();

        if ($this->requester === $user) {
            $this->requester = null;
            $this->requesterWorkout = null;
        }

        if ($this->partner === $user) {
            $this->partner = null;
            $this->partnerWorkout = null;
        }
    }

    public function hasNoWorkoutLeft(): bool
    {
        return null === $this->requesterWorkout && null === $this->partnerWorkout;
    }
}
