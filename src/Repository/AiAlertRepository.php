<?php

namespace App\Repository;

use App\Entity\AiAlert;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AiAlert>
 */
class AiAlertRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AiAlert::class);
    }

    /**
     * Find all alerts for a specific doctor, ordered by most recent first.
     */
    public function findByDoctor(mixed $doctorId): array
    {
        return $this->createQueryBuilder('a')
            ->join('a.doctor', 'd')
            ->where('d.id = :doctorId')
            ->setParameter('doctorId', $doctorId)
            ->orderBy('a.generatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find unacknowledged alerts for a specific doctor.
     */
    public function findUnacknowledgedByDoctor(mixed $doctorId): array
    {
        return $this->createQueryBuilder('a')
            ->join('a.doctor', 'd')
            ->where('d.id = :doctorId')
            ->andWhere('a.acknowledged = false')
            ->setParameter('doctorId', $doctorId)
            ->orderBy('a.generatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
