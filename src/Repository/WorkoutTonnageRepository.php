<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\WorkoutPartnership;
use App\Enum\Entity\Exercise\MeasurementType;
use App\Enum\Entity\WorkoutPartnership\WorkoutPartnershipStatusEnum;
use DateTimeImmutable;
use Doctrine\ORM\AbstractQuery;

/**
 * Requêtes de tonnage (poids × reps) — extrait de WorkoutRepository (split SRP, voir CLAUDE.md
 * TODO), responsabilité distincte de la pagination/des muscles sollicités/des comptages bruts.
 */
class WorkoutTonnageRepository
{
    /**
     * Sous-requête DQL de tonnage réutilisée par toutes les requêtes agrégeant le tonnage d'une
     * séance — évite de la dupliquer dans chaque méthode. Deux formules selon le type de mesure de
     * l'exercice : `poids × reps` pour `WEIGHT_REPS` (convention musculation habituelle), et
     * `poids` seul pour `TIME` (ex. gainage lesté) — traité comme une série à 1 répétition, pour
     * rester dans le même ordre de grandeur que le tonnage classique et pouvoir s'additionner au
     * total de la séance sans le fausser. Un exercice `TIME` sans poids ajouté (0.0, poids du
     * corps) contribue naturellement 0 au tonnage, sans cas particulier à gérer.
     *
     * Pour un exercice bodyweight (`ex2.bodyweightPercent` non-null), `s.weight` n'est que le lest
     * additionnel — le poids réellement soulevé ajoute la part de poids de corps figée à la
     * création de la série (`s.bodyweightSnapshotKg × ex2.bodyweightPercent / 100`), voir le
     * docblock de `ExerciseSet::weight`.
     */
    private const string TONNAGE_SUBQUERY_DQL = "(SELECT COALESCE(SUM(
                CASE WHEN ex2.measurementType = '" . MeasurementType::WEIGHT_REPS->value . "' THEN
                    CASE WHEN ex2.bodyweightPercent IS NOT NULL
                         THEN (COALESCE(s.bodyweightSnapshotKg, 0) * ex2.bodyweightPercent / 100 + s.weight) * s.reps
                         ELSE s.weight * s.reps
                    END
                ELSE s.weight
                END
              ), 0)
              FROM App\Entity\ExerciseSet s
              JOIN s.workoutExercise we2
              JOIN we2.exercise ex2
              WHERE we2.workout = w
            ) as tonnage";

    public function __construct(
        private readonly WorkoutRepository $workoutRepository,
    ) {
    }

    /**
     * @param string[] $workoutIds
     * @return array<string, float>
     */
    public function findTonnageByWorkoutIds(array $workoutIds): array
    {
        if (empty($workoutIds)) {
            return [];
        }

        /** @var array<int, array{workoutId: mixed, tonnage: mixed}> $rows */
        $rows = $this->workoutRepository->createQueryBuilder('w')
            ->select('w.id as workoutId')
            ->addSelect(self::TONNAGE_SUBQUERY_DQL)
            ->andWhere('w.id IN (:ids)')
            ->setParameter('ids', $workoutIds)
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($rows as $row) {
            /** @var string|\Stringable $workoutId */
            $workoutId = $row['workoutId'];
            /** @var numeric|null $tonnage */
            $tonnage = $row['tonnage'];

            $result[(string) $workoutId] = null !== $tonnage ? (float) $tonnage : 0.0;
        }

        return $result;
    }

    /**
     * Tonnage cumulé (en kg) de toutes les séances de l'utilisateur, pour le badge Tonnage — mêmes
     * règles de calcul que le reste de l'appli, via la sous-requête partagée.
     */
    public function sumTotalByUser(User $user): float
    {
        /** @var array<int, array{tonnage: mixed}> $rows */
        $rows = $this->workoutRepository->createQueryBuilder('w')
            ->select(self::TONNAGE_SUBQUERY_DQL)
            ->andWhere('w.owner = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult(AbstractQuery::HYDRATE_ARRAY);

        return array_sum(array_map(static fn (array $row): float => is_numeric($row['tonnage']) ? (float) $row['tonnage'] : 0.0, $rows));
    }

    /**
     * Toutes les séances de l'utilisateur (id, date, tonnage en kg), de la plus ancienne à la plus
     * récente — l'id départage deux séances à la même heure (UUIDv7, ordre de création). Sert à
     * dater le franchissement d'un palier de badge. `doneTogether` : séance d'une séance à deux
     * confirmée (famille Duo).
     *
     * @return list<array{id: string, performedAt: DateTimeImmutable, tonnage: float, doneTogether: bool}>
     */
    public function findTimelineByUser(User $user): array
    {
        /** @var array<int, array{id: mixed, performedAt: DateTimeImmutable, tonnage: mixed, doneTogether: mixed}> $rows */
        $rows = $this->workoutRepository->createQueryBuilder('w')
            ->select('w.id as id', 'w.performedAt as performedAt')
            ->addSelect(self::TONNAGE_SUBQUERY_DQL)
            ->addSelect(\sprintf(
                'CASE WHEN EXISTS (SELECT partnership.id FROM %s partnership WHERE partnership.status = :confirmed AND (partnership.requesterWorkout = w OR partnership.partnerWorkout = w)) THEN true ELSE false END as doneTogether',
                WorkoutPartnership::class,
            ))
            ->andWhere('w.owner = :user')
            ->setParameter('user', $user)
            ->setParameter('confirmed', WorkoutPartnershipStatusEnum::CONFIRMED)
            ->orderBy('w.performedAt', 'ASC')
            ->addOrderBy('w.id', 'ASC')
            ->getQuery()
            ->getResult(AbstractQuery::HYDRATE_ARRAY);

        return array_values(array_map(static fn (array $row): array => [
            'id' => \is_scalar($row['id']) || $row['id'] instanceof \Stringable ? (string) $row['id'] : throw new \LogicException('Unexpected workout id type.'),
            'performedAt' => $row['performedAt'],
            'tonnage' => is_numeric($row['tonnage']) ? (float) $row['tonnage'] : 0.0,
            'doneTogether' => true === $row['doneTogether'],
        ], $rows));
    }

    /**
     * Une ligne par séance (date + tonnage en kg) sur la plage donnée, triée chronologiquement.
     * Sert de base à toutes les granularités du graphique de tonnage (jour, semaine, mois) et au
     * calendrier heatmap, le regroupement se fait ensuite en PHP.
     *
     * @return array<int, array{performedAt: DateTimeImmutable, tonnage: float}>
     */
    public function findTonnageSeriesByUser(User $user, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        /** @var array<int, array{performedAt: mixed, tonnage: mixed}> $rows */
        $rows = $this->workoutRepository->createQueryBuilder('w')
            ->select('w.performedAt as performedAt')
            ->addSelect(self::TONNAGE_SUBQUERY_DQL)
            ->andWhere('w.owner = :user')
            ->andWhere('w.performedAt >= :start')
            ->andWhere('w.performedAt <= :end')
            ->setParameter('user', $user)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('w.performedAt', 'ASC')
            ->getQuery()
            ->getResult(AbstractQuery::HYDRATE_ARRAY);

        $result = [];
        foreach ($rows as $row) {
            /** @var \DateTimeImmutable $performedAt */
            $performedAt = $row['performedAt'];
            /** @var numeric $tonnage */
            $tonnage = $row['tonnage'];

            $result[] = [
                'performedAt' => $performedAt,
                'tonnage' => (float) $tonnage,
            ];
        }

        return $result;
    }
}
