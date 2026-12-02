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
     * Séances de l'utilisateur ce jour-là (date murale, sans fuseau) qui ne figurent dans aucune
     * séance à deux : celles qu'il peut relier à une demande.
     *
     * @return list<Workout>
     */
    public function findUnlinkedWorkoutsOfDay(User $owner, \DateTimeImmutable $day): array
    {
        $start = $day->setTime(0, 0);

        /** @var list<Workout> $workouts */
        $workouts = $this->getEntityManager()->createQueryBuilder()
            ->select('w', 'routine')
            ->from(Workout::class, 'w')
            ->leftJoin('w.routine', 'routine')
            ->where('w.owner = :owner')
            ->andWhere('w.performedAt >= :start AND w.performedAt < :end')
            ->andWhere(\sprintf(
                'NOT EXISTS (SELECT p.id FROM %s p WHERE p.requesterWorkout = w OR p.partnerWorkout = w)',
                WorkoutPartnership::class,
            ))
            ->setParameter('owner', $owner)
            ->setParameter('start', $start)
            ->setParameter('end', $start->modify('+1 day'))
            ->orderBy('w.performedAt', 'ASC')
            ->getQuery()
            ->getResult();

        return $workouts;
    }
}
