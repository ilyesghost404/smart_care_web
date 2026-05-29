<?php

namespace App\Repository;

use App\Entity\DoctorProfile;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DoctorProfile>
 */
class DoctorProfileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DoctorProfile::class);
    }

    /**
     * Find all doctors with their user data eagerly loaded.
     */
    public function findAllWithUser(): array
    {
        return $this->createQueryBuilder('d')
            ->leftJoin('d.user', 'u')
            ->addSelect('u')
            ->orderBy('u.firstName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findBySpecialization(string $specialization): array
    {
        return $this->createQueryBuilder('d')
            ->leftJoin('d.user', 'u')
            ->addSelect('u')
            ->where('LOWER(d.specialization) LIKE :spec')
            ->setParameter('spec', '%' . strtolower($specialization) . '%')
            ->getQuery()
            ->getResult();
    }
}
