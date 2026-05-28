<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Message\ProcessEventMessage;
use App\Repository\EventRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

final class FailedProcessEventSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EventRepository $events,
        private readonly LoggerInterface $eventsLogger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Messenger decide d'abord du retry puis transfere le message vers la DLQ.
        return [WorkerMessageFailedEvent::class => ['onMessageFailed', -200]];
    }

    public function onMessageFailed(WorkerMessageFailedEvent $workerEvent): void
    {
        $message = $workerEvent->getEnvelope()->getMessage();

        if ($workerEvent->willRetry() || !$message instanceof ProcessEventMessage) {
            return;
        }

        $this->entityManager->wrapInTransaction(function () use ($message, $workerEvent): void {
            $event = $this->events->findForProcessing($message->getEventId());

            if (null === $event || $event->isProcessed()) {
                return;
            }

            $event->markFailed($workerEvent->getThrowable()->getMessage());
            $this->entityManager->flush();
        });

        $this->eventsLogger->error('event.failed_sent_to_dlq', [
            'event_id' => $message->getEventId(),
            'error' => $workerEvent->getThrowable()->getMessage(),
        ]);
    }
}
