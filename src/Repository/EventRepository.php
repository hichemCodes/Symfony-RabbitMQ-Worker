<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Event;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Event> */
final class EventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Event::class);
    }

    /**
     * L'appelant doit ouvrir une transaction avant cette methode en PostgreSQL.
     */
    public function findForProcessing(string $eventId): ?Event
    {
        if ($this->getEntityManager()->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            return $this->getEntityManager()->find(Event::class, $eventId, LockMode::PESSIMISTIC_WRITE);
        }

        return $this->find($eventId);
    }
}
