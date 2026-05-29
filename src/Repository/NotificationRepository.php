<?php

namespace App\Repository;

use App\Entity\Notification;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    public function getUnreadCount(User $user): int
    {
        return (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->where('n.user = :user')
            ->andWhere('n.isRead = false')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function getUserNotifications(User $user, int $limit = 50): array
    {
        return $this->createQueryBuilder('n')
            ->where('n.user = :user')
            ->setParameter('user', $user)
            ->orderBy('n.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function markAllAsRead(User $user): void
    {
        $this->createQueryBuilder('n')
            ->update()
            ->set('n.isRead', 'true')
            ->where('n.user = :user')
            ->andWhere('n.isRead = false')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }

    public function countEmergencyAlertsInLastMinute(string $patientName): int
    {
        $oneMinAgo = new \DateTime('-1 minute');
        return (int) $this->createQueryBuilder('n')
            ->select('COUNT(n.id)')
            ->where('n.title = :title')
            ->andWhere('n.createdAt >= :since')
            ->andWhere('n.content LIKE :search')
            ->setParameter('title', '🚨 Alerte urgence patient')
            ->setParameter('since', $oneMinAgo)
            ->setParameter('search', '%Le patient ' . $patientName . ' a partagé%')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function cleanOldEmergencyAlerts(): void
    {
        $cutoff = new \DateTime('-24 hours');
        $this->createQueryBuilder('n')
            ->delete()
            ->where('n.title = :title')
            ->andWhere('n.createdAt < :cutoff')
            ->setParameter('title', '🚨 Alerte urgence patient')
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->execute();
    }

    /** @return Notification[] */
    public function findActiveAlertsForUser(User $user): array
    {
        $this->cleanOldEmergencyAlerts();

        return $this->createQueryBuilder('n')
            ->where('n.user = :user')
            ->andWhere('n.title = :title')
            ->setParameter('user', $user)
            ->setParameter('title', '🚨 Alerte urgence patient')
            ->orderBy('n.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
