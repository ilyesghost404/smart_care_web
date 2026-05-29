<?php

namespace App\Repository;

use App\Entity\Message;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Message>
 */
class MessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Message::class);
    }

    /**
     * Get unique contacts (users) the given user has conversed with
     */
    public function getContacts(User $user): array
    {
        $qb = $this->createQueryBuilder('m')
            ->select('DISTINCT s.id as senderId, r.id as receiverId')
            ->leftJoin('m.sender', 's')
            ->leftJoin('m.receiver', 'r')
            ->where('m.sender = :user OR m.receiver = :user')
            ->setParameter('user', $user);

        return $qb->getQuery()->getResult();
    }

    /**
     * Get the full chat history between two users, ordered by date ascending.
     */
    public function getConversationHistory(User $viewer, User $other): array
    {
        return $this->createQueryBuilder('m')
            ->where('(m.sender = :viewer AND m.receiver = :other AND m.deletedBySender = false)')
            ->orWhere('(m.sender = :other AND m.receiver = :viewer AND m.deletedByReceiver = false)')
            ->setParameter('viewer', $viewer)
            ->setParameter('other', $other)
            ->orderBy('m.sentAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Mark all unread messages from a sender to a receiver as read.
     */
    public function markAsRead(User $sender, User $receiver): void
    {
        $this->createQueryBuilder('m')
            ->update()
            ->set('m.isRead', 'true')
            ->where('m.sender = :sender')
            ->andWhere('m.receiver = :receiver')
            ->andWhere('m.isRead = false')
            ->setParameter('sender', $sender)
            ->setParameter('receiver', $receiver)
            ->getQuery()
            ->execute();
    }

    /**
     * Get messages sent between two users after a specific ID or timestamp.
     */
    public function getMessagesSince(User $viewer, User $other, $lastId = null): array
    {
        $qb = $this->createQueryBuilder('m')
            ->where('(m.sender = :viewer AND m.receiver = :other AND m.deletedBySender = false)')
            ->orWhere('(m.sender = :other AND m.receiver = :viewer AND m.deletedByReceiver = false)')
            ->setParameter('viewer', $viewer)
            ->setParameter('other', $other);

        if ($lastId) {
            $qb->andWhere('m.id > :lastId')
               ->setParameter('lastId', $lastId);
        }

        return $qb->orderBy('m.sentAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function getUnreadCount(User $user): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->where('m.receiver = :user')
            ->andWhere('m.isRead = false')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Get the last message from each recent conversation the user has.
     */
    public function getLatestConversations(User $user, int $limit = 5): array
    {
        $allMessages = $this->createQueryBuilder('m')
            ->where('m.sender = :user OR m.receiver = :user')
            ->setParameter('user', $user)
            ->orderBy('m.sentAt', 'DESC')
            ->getQuery()
            ->getResult();

        $conversations = [];
        $seenPairs = [];

        foreach ($allMessages as $msg) {
            $otherUser = ($msg->getSender()->getId() === $user->getId()) 
                ? $msg->getReceiver() 
                : $msg->getSender();
            
            $otherId = (string) $otherUser->getId();
            
            if (!isset($seenPairs[$otherId])) {
                $conversations[] = [
                    'message' => $msg,
                    'otherUser' => $otherUser
                ];
                $seenPairs[$otherId] = true;
                if (count($conversations) >= $limit) break;
            }
        }

        return $conversations;
    }
}
