<?php

namespace App\Repository;

use App\Entity\DoctorAnalytics;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DoctorAnalytics>
 */
class DoctorAnalyticsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DoctorAnalytics::class);
    }

    public function findByDoctorId(string $doctorProfileId): ?DoctorAnalytics
    {
        return $this->createQueryBuilder('a')
            ->where('a.doctor = :docId')
            ->setParameter('docId', $doctorProfileId)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
