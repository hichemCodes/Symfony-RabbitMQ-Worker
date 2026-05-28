<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\ProcessEventMessage;
use App\Repository\EventRepository;
use App\Service\EventProcessor;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Throwable;

#[AsMessageHandler]
final class ProcessEventMessageHandler
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EventRepository $events,
        private readonly EventProcessor $processor,
        private readonly LoggerInterface $eventsLogger,
    ) {
    }

    public function __invoke(ProcessEventMessage $message): void
    {
        $this->eventsLogger->info('event.consumed', [
            'event_id' => $message->getEventId(),
            'event_type' => $message->getType(),
        ]);

        $processingError = null;
        $alreadyProcessed = false;

        $this->entityManager->wrapInTransaction(function () use ($message, &$processingError, &$alreadyProcessed): void {
            $event = $this->events->findForProcessing($message->getEventId());

            if (null === $event) {
                throw new UnrecoverableMessageHandlingException(sprintf('Event "%s" not found.', $message->getEventId()));
            }

            if ($event->isProcessed()) {
                $alreadyProcessed = true;

                return;
            }

            try {
                $result = $this->processor->process($message->getPayload());
                $event->markProcessed($result);
            } catch (Throwable $exception) {
                $event->recordProcessingError($exception->getMessage());
                $processingError = $exception;
            }

            $this->entityManager->flush();
        });

        if ($alreadyProcessed) {
            $this->eventsLogger->info('event.processing_skipped_already_processed', [
                'event_id' => $message->getEventId(),
            ]);

            return;
        }

        if ($processingError instanceof Throwable) {
            $this->eventsLogger->warning('event.processing_failed', [
                'event_id' => $message->getEventId(),
                'error' => $processingError->getMessage(),
            ]);

            throw $processingError;
        }

        $this->eventsLogger->info('event.processed', [
            'event_id' => $message->getEventId(),
        ]);
    }
}
