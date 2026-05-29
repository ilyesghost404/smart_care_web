<?php

namespace App\Repository;

use App\Entity\Appointment;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Appointment>
 */
class AppointmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Appointment::class);
    }

    /**
     * Find all appointments with relations eagerly loaded.
     */
    public function findAllWithRelations(): array
    {
        return $this->createQueryBuilder('a')
            ->leftJoin('a.patient', 'p')->addSelect('p')
            ->leftJoin('p.patientRecord', 'pr')->addSelect('pr')
            ->leftJoin('a.doctor', 'd')->addSelect('d')
            ->leftJoin('d.doctorProfile', 'dp')->addSelect('dp')
            ->leftJoin('a.service', 's')->addSelect('s')
            ->orderBy('a.urgencyScore', 'DESC')
            ->addOrderBy('a.appointmentDate', 'DESC')
            ->addOrderBy('a.appointmentTime', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Check if a doctor already has an appointment at the given date and time.
     */
    public function hasConflict(mixed $doctorId, \DateTimeInterface $date, \DateTimeInterface $time, mixed $excludeId = null): bool
    {
        $qb = $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.doctor = :doctorId')
            ->andWhere('a.appointmentDate = :date')
            ->andWhere('a.appointmentTime = :time')
            ->andWhere('a.status != :cancelled')
            ->setParameter('doctorId', $doctorId)
            ->setParameter('date', $date)
            ->setParameter('time', $time)
            ->setParameter('cancelled', Appointment::STATUS_CANCELLED);

        if ($excludeId) {
            $qb->andWhere('a.id != :excludeId')
               ->setParameter('excludeId', $excludeId);
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }

    /**
     * Find today's appointments.
     */
    public function findToday(): array
    {
        return $this->createQueryBuilder('a')
            ->leftJoin('a.patient', 'p')->addSelect('p')
            ->leftJoin('p.patientRecord', 'pr')->addSelect('pr')
            ->leftJoin('a.doctor', 'd')->addSelect('d')
            ->leftJoin('d.doctorProfile', 'dp')->addSelect('dp')
            ->where('a.appointmentDate = :today')
            ->setParameter('today', new \DateTime('today'))
            ->orderBy('a.appointmentTime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find upcoming appointments (from today forward).
     */
    public function findUpcoming(int $limit = 10): array
    {
        return $this->createQueryBuilder('a')
            ->leftJoin('a.patient', 'p')->addSelect('p')
            ->leftJoin('p.patientRecord', 'pr')->addSelect('pr')
            ->leftJoin('a.doctor', 'd')->addSelect('d')
            ->leftJoin('d.doctorProfile', 'dp')->addSelect('dp')
            ->where('a.appointmentDate >= :today')
            ->andWhere('a.status != :cancelled')
            ->setParameter('today', new \DateTime('today'))
            ->setParameter('cancelled', Appointment::STATUS_CANCELLED)
            ->orderBy('a.appointmentDate', 'ASC')
            ->addOrderBy('a.appointmentTime', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countByStatus(string $status, ?int $serviceId = null): int
    {
        $qb = $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.status = :status')
            ->setParameter('status', $status);

        if ($serviceId) {
            $qb->andWhere('a.service = :serviceId')
               ->setParameter('serviceId', $serviceId);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Check if a patient already has an appointment at the given date and time.
     */
    public function hasPatientConflict(mixed $patientId, \DateTimeInterface $date, \DateTimeInterface $time, mixed $excludeId = null): bool
    {
        $qb = $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.patient = :patientId')
            ->andWhere('a.appointmentDate = :date')
            ->andWhere('a.appointmentTime = :time')
            ->andWhere('a.status != :cancelled')
            ->setParameter('patientId', $patientId)
            ->setParameter('date', $date)
            ->setParameter('time', $time)
            ->setParameter('cancelled', Appointment::STATUS_CANCELLED);

        if ($excludeId) {
            $qb->andWhere('a.id != :excludeId')
               ->setParameter('excludeId', $excludeId);
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }

    /**
     * Unified method to find appointments based on user role with filtering and pagination.
     */
    public function findPaginatedFiltered(User $user, array $filters = [], int $page = 1, int $limit = 10): array
    {
        $qb = $this->createQueryBuilder('a')
            ->leftJoin('a.patient', 'p')->addSelect('p')
            ->leftJoin('p.patientRecord', 'pr')->addSelect('pr')
            ->leftJoin('a.doctor', 'd')->addSelect('d')
            ->leftJoin('d.doctorProfile', 'dp')->addSelect('dp')
            ->leftJoin('a.service', 's')->addSelect('s');

        // Role-based access control
        if ($user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_RECEPTIONIST')) {
            // Admin and Receptionists see all
        } elseif ($user->hasRole('ROLE_DOCTOR')) {
            $qb->andWhere('a.doctor = :doctor_user')->setParameter('doctor_user', $user);
        } else {
            $qb->andWhere('a.patient = :patient_user')->setParameter('patient_user', $user);
        }

        // Apply filters
        if (!empty($filters['query'])) {
            $qb->andWhere('LOWER(p.firstName) LIKE :q OR LOWER(p.lastName) LIKE :q OR LOWER(d.firstName) LIKE :q OR LOWER(d.lastName) LIKE :q')
               ->setParameter('q', '%' . strtolower($filters['query']) . '%');
        }

        if (!empty($filters['status'])) {
            $qb->andWhere('a.status = :status')
               ->setParameter('status', $filters['status']);
        }

        if (!empty($filters['date'])) {
            $qb->andWhere('a.appointmentDate = :date')
               ->setParameter('date', new \DateTime($filters['date']));
        }

        $qb->orderBy('a.appointmentDate', 'DESC')
           ->addOrderBy('a.appointmentTime', 'DESC')
           ->setFirstResult(($page - 1) * $limit)
           ->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    public function countFiltered(User $user, array $filters = []): int
    {
        $qb = $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->leftJoin('a.patient', 'p')
            ->leftJoin('a.doctor', 'd');

        if ($user->hasRole('ROLE_ADMIN') || $user->hasRole('ROLE_RECEPTIONIST')) {
            // Admin and Receptionists see all
        } elseif ($user->hasRole('ROLE_DOCTOR')) {
            $qb->andWhere('a.doctor = :doctor_user')->setParameter('doctor_user', $user);
        } else {
            $qb->andWhere('a.patient = :patient_user')->setParameter('patient_user', $user);
        }

        if (!empty($filters['query'])) {
            $qb->andWhere('LOWER(p.firstName) LIKE :q OR LOWER(p.lastName) LIKE :q OR LOWER(d.firstName) LIKE :q OR LOWER(d.lastName) LIKE :q')
               ->setParameter('q', '%' . strtolower($filters['query']) . '%');
        }

        if (!empty($filters['status'])) {
            $qb->andWhere('a.status = :status')
               ->setParameter('status', $filters['status']);
        }

        if (!empty($filters['date'])) {
            $qb->andWhere('a.appointmentDate = :date')
               ->setParameter('date', new \DateTime($filters['date']));
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Legacy method (kept for compatibility during transition if needed)
     */
    public function findAllFilteredWithRelations(User $user): array
    {
        return $this->findPaginatedFiltered($user, [], 1, 1000);
    }

    /**
     * Get counts of appointments per day for the last N days.
     */
    public function countDailyLastDays(int $days = 7): array
    {
        $fromDate = (new \DateTime())->modify("-$days days")->setTime(0, 0);

        return $this->createQueryBuilder('a')
            ->select('a.appointmentDate as date, COUNT(a.id) as count')
            ->where('a.appointmentDate >= :fromDate')
            ->andWhere('a.status != :cancelled')
            ->setParameter('fromDate', $fromDate)
            ->setParameter('cancelled', Appointment::STATUS_CANCELLED)
            ->groupBy('a.appointmentDate')
            ->orderBy('a.appointmentDate', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Get appointment count per doctor for workload analysis.
     */
    public function getWorkloadPerDoctor(): array
    {
        return $this->createQueryBuilder('a')
            ->select('d.firstName as firstName, d.lastName as lastName, COUNT(a.id) as count')
            ->join('a.doctor', 'd')
            ->where('a.status != :cancelled')
            ->setParameter('cancelled', Appointment::STATUS_CANCELLED)
            ->groupBy('d.id')
            ->orderBy('count', 'DESC')
            ->getQuery()
            ->getResult();
    }
    /**
     * Get the number of appointments scheduled within the current week.
     */
    public function countThisWeek(): int
    {
        $startOfWeek = (new \DateTime())->modify('monday this week')->setTime(0, 0);
        $endOfWeek = (new \DateTime())->modify('sunday this week')->setTime(23, 59, 59);

        return (int) $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.appointmentDate BETWEEN :start AND :end')
            ->andWhere('a.status != :cancelled')
            ->setParameter('start', $startOfWeek)
            ->setParameter('end', $endOfWeek)
            ->setParameter('cancelled', Appointment::STATUS_CANCELLED)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countPreviousCancellations(User $patient): int
    {
        return (int) $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.patient = :patient')
            ->andWhere('a.status = :status')
            ->setParameter('patient', $patient)
            ->setParameter('status', Appointment::STATUS_CANCELLED)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countPreviousNoShows(User $patient): int
    {
        return (int) $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.patient = :patient')
            ->andWhere('a.status = :status')
            ->setParameter('patient', $patient)
            ->setParameter('status', Appointment::STATUS_NO_SHOW)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countPreviousCompleted(User $patient): int
    {
        return (int) $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('a.patient = :patient')
            ->andWhere('a.status = :status')
            ->setParameter('patient', $patient)
            ->setParameter('status', Appointment::STATUS_COMPLETED)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
