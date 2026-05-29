<?php

namespace App\Repository;

use App\Entity\ChatMessage;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ChatMessage>
 */
class ChatMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChatMessage::class);
    }

    /**
     * Find all non-expired messages for a user, ordered chronologically.
     */
    public function findConversation(User $user): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.user = :user')
            ->andWhere('m.expiresAt > :now')
            ->setParameter('user', $user)
            ->setParameter('now', new \DateTime())
            ->orderBy('m.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Delete all expired messages (cleanup).
     */
    public function purgeExpired(): int
    {
        return $this->createQueryBuilder('m')
            ->delete()
            ->where('m.expiresAt < :now')
            ->setParameter('now', new \DateTime())
            ->getQuery()
            ->execute();
    }

    /**
     * Clear chat history for a specific user.
     */
    public function clearForUser(User $user): int
    {
        return $this->createQueryBuilder('m')
            ->delete()
            ->where('m.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }
}
