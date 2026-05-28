<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\Event;
use App\Enum\EventStatus;
use App\EventSubscriber\FailedProcessEventSubscriber;
use App\Message\ProcessEventMessage;
use App\MessageHandler\ProcessEventMessageHandler;
use App\Repository\EventRepository;
use App\Tests\ResetDatabaseTrait;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Uid\Uuid;

final class ProcessEventMessageHandlerTest extends KernelTestCase
{
    use ResetDatabaseTrait;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
        $this->resetDatabase();
    }

    public function testProcessingIsIdempotentOnceEventIsProcessed(): void
    {
        $eventId = Uuid::v7()->toRfc4122();
        $payload = ['amount' => 1250, 'currency' => 'EUR'];
        $message = new ProcessEventMessage($eventId, 'payment.received', $payload);
        $entityManager = $this->resetDatabase();
        $entityManager->persist(new Event($eventId, 'payment.received', $payload));
        $entityManager->flush();

        /** @var ProcessEventMessageHandler $handler */
        $handler = static::getContainer()->get(ProcessEventMessageHandler::class);
        $handler($message);

        $entityManager->clear();
        $processed = static::getContainer()->get(EventRepository::class)->find($eventId);
        self::assertNotNull($processed);
        self::assertSame(EventStatus::Processed, $processed->getStatus());
        self::assertNotNull($processed->getResult());
        $processedAt = $processed->getProcessedAt();

        $handler($message);

        $entityManager->clear();
        $processedAgain = static::getContainer()->get(EventRepository::class)->find($eventId);
        self::assertNotNull($processedAgain);
        self::assertEquals($processedAt, $processedAgain->getProcessedAt());
    }

    public function testEventIsMarkedFailedAfterFinalHandlingFailure(): void
    {
        $eventId = Uuid::v7()->toRfc4122();
        $payload = ['simulate_failure' => true];
        $message = new ProcessEventMessage($eventId, 'report.generate', $payload);
        $entityManager = $this->resetDatabase();
        $entityManager->persist(new Event($eventId, 'report.generate', $payload));
        $entityManager->flush();

        /** @var ProcessEventMessageHandler $handler */
        $handler = static::getContainer()->get(ProcessEventMessageHandler::class);

        try {
            $handler($message);
            self::fail('The simulated processing exception was expected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('Echec simule', $exception->getMessage());
        }

        $entityManager->clear();
        $pending = static::getContainer()->get(EventRepository::class)->find($eventId);
        self::assertNotNull($pending);
        self::assertSame(EventStatus::Pending, $pending->getStatus());
        self::assertNotNull($pending->getError());

        /** @var FailedProcessEventSubscriber $subscriber */
        $subscriber = static::getContainer()->get(FailedProcessEventSubscriber::class);
        $subscriber->onMessageFailed(new WorkerMessageFailedEvent(
            new Envelope($message),
            'async',
            new RuntimeException('Retries exhausted.'),
        ));

        $entityManager->clear();
        $failed = static::getContainer()->get(EventRepository::class)->find($eventId);
        self::assertNotNull($failed);
        self::assertSame(EventStatus::Failed, $failed->getStatus());
        self::assertSame('Retries exhausted.', $failed->getError());
    }
}
