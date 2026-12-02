<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Non `final` : doublé par les tests unitaires des services de séance à deux.
 *
 * @extends ServiceEntityRepository<WorkoutPartnership>
 */
class WorkoutPartnershipRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WorkoutPartnership::class);
    }

    /**
     * Toute ligne où figure la séance, quel que soit son côté ou son statut : une séance n'en a
     * jamais plus d'une.
     */
    public function findInvolvingWorkout(Workout $workout): ?WorkoutPartnership
    {
        /** @var ?WorkoutPartnership $partnership */
        $partnership = $this->createQueryBuilder('p')
            ->where('p.requesterWorkout = :workout OR p.partnerWorkout = :workout')
            ->setParameter('workout', $workout)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $partnership;
    }

    /**
     * @return list<WorkoutPartnership>
     */
    public function findInvolvingUser(User $user): array
    {
        /** @var list<WorkoutPartnership> $partnerships */
        $partnerships = $this->createQueryBuilder('p')
            ->where('p.requester = :user OR p.partner = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();

        return $partnerships;
    }

    /**
     * @return list<WorkoutPartnership>
     */
    public function findPendingBetween(User $first, User $second): array
    {
        /** @var list<WorkoutPartnership> $partnerships */
        $partnerships = $this->createQueryBuilder('p')
            ->where('p.status = :pending')
            ->andWhere('(p.requester = :first AND p.partner = :second) OR (p.requester = :second AND p.partner = :first)')
            ->setParameter('pending', WorkoutPartnershipStatusEnum::PENDING)
            ->setParameter('first', $first)
            ->setParameter('second', $second)
            ->getQuery()
            ->getResult();

        return $partnerships;
    }
}
