<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Message\ProcessEventMessage;
use App\Tests\ResetDatabaseTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Uid\Uuid;

final class EventControllerTest extends WebTestCase
{
    use ResetDatabaseTrait;

    public function testPostEventValidatesItsJsonBody(): void
    {
        $client = static::createClient();
        $this->resetDatabase();

        $client->request(
            'POST',
            '/events',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: '{"type":"","payload":[]}',
        );

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('payload', (string) $client->getResponse()->getContent());
    }

    public function testPostEventPersistsPendingEventAndDispatchesMessage(): void
    {
        $client = static::createClient();
        $this->resetDatabase();

        $client->request(
            'POST',
            '/events',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: '{"type":"invoice.created","payload":{"invoice_id":42}}',
        );

        self::assertResponseStatusCodeSame(202);

        /** @var array{event_id: string, status: string} $created */
        $created = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue(Uuid::isValid($created['event_id']));
        self::assertSame('PENDING', $created['status']);

        /** @var InMemoryTransport $transport */
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertCount(1, $transport->getSent());
        self::assertInstanceOf(ProcessEventMessage::class, $transport->getSent()[0]->getMessage());

        $client->request('GET', '/events/'.$created['event_id']);

        self::assertResponseIsSuccessful();
        /** @var array{status: string, result: mixed} $status */
        $status = json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('PENDING', $status['status']);
        self::assertNull($status['result']);
    }
}
