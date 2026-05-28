<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Event;
use App\Message\ProcessEventMessage;
use App\Repository\EventRepository;
use Doctrine\ORM\EntityManagerInterface;
use JsonException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;
use Throwable;

final class EventController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EventRepository $events,
        private readonly MessageBusInterface $messageBus,
        private readonly LoggerInterface $eventsLogger,
    ) {
    }

    #[Route('/events', name: 'events_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        try {
            $body = json_decode($request->getContent(), false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return new JsonResponse(['error' => 'Le corps JSON est invalide.'], Response::HTTP_BAD_REQUEST);
        }

        if (!$body instanceof \stdClass
            || !property_exists($body, 'type')
            || !is_string($body->type)
            || '' === trim($body->type)
            || strlen($body->type) > 100
            || !property_exists($body, 'payload')
            || !$body->payload instanceof \stdClass
        ) {
            return new JsonResponse(
                ['error' => 'Le champ "type" doit etre une chaine non vide et "payload" un objet JSON.'],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode(json_encode($body->payload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $event = new Event(Uuid::v7()->toRfc4122(), trim($body->type), $payload);

        $this->entityManager->persist($event);
        $this->entityManager->flush();

        $this->eventsLogger->info('event.created', [
            'event_id' => $event->getId(),
            'event_type' => $event->getType(),
        ]);

        try {
            $this->messageBus->dispatch(new ProcessEventMessage($event->getId(), $event->getType(), $event->getPayload()));
        } catch (Throwable $exception) {
            $event->markFailed('Impossible de publier le message dans RabbitMQ.');
            $this->entityManager->flush();

            $this->eventsLogger->error('event.dispatch_failed', [
                'event_id' => $event->getId(),
                'error' => $exception->getMessage(),
            ]);

            return new JsonResponse(
                ['event_id' => $event->getId(), 'status' => $event->getStatus()->value, 'error' => 'Publication impossible.'],
                Response::HTTP_SERVICE_UNAVAILABLE,
            );
        }

        $this->eventsLogger->info('event.dispatched', ['event_id' => $event->getId()]);

        return new JsonResponse(
            ['event_id' => $event->getId(), 'status' => $event->getStatus()->value],
            Response::HTTP_ACCEPTED,
            ['Location' => $this->generateUrl('events_show', ['eventId' => $event->getId()])],
        );
    }

    #[Route('/events/{eventId}', name: 'events_show', methods: ['GET'])]
    public function show(string $eventId): JsonResponse
    {
        $event = $this->events->find($eventId);

        if (null === $event) {
            return new JsonResponse(['error' => 'Evenement introuvable.'], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse([
            'event_id' => $event->getId(),
            'type' => $event->getType(),
            'status' => $event->getStatus()->value,
            'created_at' => $event->getCreatedAt()->format(DATE_ATOM),
            'processed_at' => $event->getProcessedAt()?->format(DATE_ATOM),
            'error' => $event->getError(),
            'result' => $event->getResult(),
        ]);
    }
}
