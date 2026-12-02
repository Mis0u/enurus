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

    /**
     * Demandes en attente reçues, avec de quoi décrire la séance du demandeur sans requête de
     * plus (exercices et séries pour les compteurs).
     *
     * @return list<WorkoutPartnership>
     */
    public function findPendingForPartner(User $partner): array
    {
        /** @var list<WorkoutPartnership> $partnerships */
        $partnerships = $this->createQueryBuilder('p')
            ->addSelect('requester', 'workout', 'routine', 'workoutExercise', 'exerciseSet')
            ->join('p.requester', 'requester')
            ->join('p.requesterWorkout', 'workout')
            ->leftJoin('workout.routine', 'routine')
            ->leftJoin('workout.workoutExercises', 'workoutExercise')
            ->leftJoin('workoutExercise.exerciseSets', 'exerciseSet')
            ->where('p.partner = :partner')
            ->andWhere('p.status = :pending')
            ->setParameter('partner', $partner)
            ->setParameter('pending', WorkoutPartnershipStatusEnum::PENDING)
            ->orderBy('p.requestedAt', 'DESC')
            ->getQuery()
            ->getResult();

        return $partnerships;
    }

    public function countPendingForPartner(User $partner): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.partner = :partner')
            ->andWhere('p.status = :pending')
            ->setParameter('partner', $partner)
            ->setParameter('pending', WorkoutPartnershipStatusEnum::PENDING)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Séances à deux confirmées où figure au moins l'une de ces séances, d'un côté ou de l'autre.
     *
     * @param list<Workout> $workouts
     *
     * @return list<WorkoutPartnership>
     */
    public function findConfirmedInvolvingWorkouts(array $workouts): array
    {
        if ([] === $workouts) {
            return [];
        }

        /** @var list<WorkoutPartnership> $partnerships */
        $partnerships = $this->createQueryBuilder('p')
            ->addSelect('requester', 'partner')
            ->leftJoin('p.requester', 'requester')
            ->leftJoin('p.partner', 'partner')
            ->where('p.status = :confirmed')
            ->andWhere('p.requesterWorkout IN (:workouts) OR p.partnerWorkout IN (:workouts)')
            ->setParameter('confirmed', WorkoutPartnershipStatusEnum::CONFIRMED)
            ->setParameter('workouts', $workouts)
            ->getQuery()
            ->getResult();

        return $partnerships;
    }

    /**
     * Séances de l'utilisateur faites à deux et confirmées (famille de badges Duo). Une séance
     * supprimée ne compte plus, même si la mention reste figée chez l'autre.
     */
    public function countConfirmedWorkoutsOf(User $user): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.status = :confirmed')
            ->andWhere('(p.requester = :user AND p.requesterWorkout IS NOT NULL) OR (p.partner = :user AND p.partnerWorkout IS NOT NULL)')
            ->setParameter('confirmed', WorkoutPartnershipStatusEnum::CONFIRMED)
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
