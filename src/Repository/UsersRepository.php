<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UsersRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        $user->setPasswordHash($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    public function findByRole(string $role): array
    {
        // Don't include Admins in operational roles (Doctor, Receptionist) to keep their notifications clean
        $sql = "SELECT u.* FROM users u WHERE u.roles::text LIKE :role AND u.roles::text NOT LIKE '%ROLE_ADMIN%'";
        
        $rsm = new \Doctrine\ORM\Query\ResultSetMappingBuilder($this->getEntityManager());
        $rsm->addRootEntityFromClassMetadata(User::class, 'u');
        
        return $this->getEntityManager()
            ->createNativeQuery($sql, $rsm)
            ->setParameter('role', '%' . $role . '%')
            ->getResult();
    }

    public function findPaginatedFiltered(string $role = null, string $query = null, int $page = 1, int $limit = 10): array
    {
        $rsm = new \Doctrine\ORM\Query\ResultSetMappingBuilder($this->getEntityManager());
        $rsm->addRootEntityFromClassMetadata(User::class, 'u');

        $sql = "SELECT " . $rsm->generateSelectClause() . " FROM users u WHERE 1=1";
        
        // If we are looking for a specific staff role, exclude Admins unless explicitly looking for Admins
        if ($role && $role !== 'ROLE_ADMIN') {
            $sql .= " AND u.roles::text LIKE :role AND u.roles::text NOT LIKE '%ROLE_ADMIN%'";
        } elseif ($role === 'ROLE_ADMIN') {
            $sql .= " AND u.roles::text LIKE :role";
        }
        
        $params = [];
        if ($role) $params['role'] = '%' . $role . '%';

        if ($query) {
            $sql .= " AND (LOWER(u.first_name) LIKE :q OR LOWER(u.last_name) LIKE :q OR LOWER(u.email) LIKE :q)";
            $params['q'] = '%' . strtolower($query) . '%';
        }

        $sql .= " ORDER BY u.first_name ASC LIMIT :limit OFFSET :offset";
        
        $nativeQuery = $this->getEntityManager()->createNativeQuery($sql, $rsm);
        foreach ($params as $key => $val) {
            $nativeQuery->setParameter($key, $val);
        }
        $nativeQuery->setParameter('limit', $limit);
        $nativeQuery->setParameter('offset', ($page - 1) * $limit);

        return $nativeQuery->getResult();
    }

    public function countFiltered(string $role = null, string $query = null): int
    {
        $sql = "SELECT COUNT(*) FROM users u WHERE 1=1";
        
        if ($role && $role !== 'ROLE_ADMIN') {
            $sql .= " AND u.roles::text LIKE :role AND u.roles::text NOT LIKE '%ROLE_ADMIN%'";
        } elseif ($role === 'ROLE_ADMIN') {
            $sql .= " AND u.roles::text LIKE :role";
        }

        $params = [];
        if ($role) $params['role'] = '%' . $role . '%';

        if ($query) {
            $sql .= " AND (LOWER(u.first_name) LIKE :q OR LOWER(u.last_name) LIKE :q OR LOWER(u.email) LIKE :q)";
            $params['q'] = '%' . strtolower($query) . '%';
        }

        $conn = $this->getEntityManager()->getConnection();
        return (int) $conn->fetchOne($sql, $params);
    }

    /**
     * Legacy search method
     */
    public function search(string $query): array
    {
        return $this->findPaginatedFiltered(null, $query, 1, 100);
    }

    public function findByAssignedDoctor(User $doctor): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.assignedDoctor = :doc')
            ->setParameter('doc', $doctor)
            ->getQuery()
            ->getResult();
    }

    /**
     * Finds patients who have at least one appointment with the given doctor.
     */
    public function findPatientsForDoctor(User $doctor): array
    {
        return $this->createQueryBuilder('u')
            ->innerJoin('u.appointmentsAsPatient', 'a')
            ->where('a.doctor = :doc')
            ->setParameter('doc', $doctor)
            ->orderBy('u.lastName', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
