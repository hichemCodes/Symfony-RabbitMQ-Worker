<?php

declare(strict_types=1);

namespace App\Message;

final readonly class ProcessEventMessage
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        private string $eventId,
        private string $type,
        private array $payload,
    ) {
    }

    public function getEventId(): string
    {
        return $this->eventId;
    }

    public function getType(): string
    {
        return $this->type;
    }

    /** @return array<string, mixed> */
    public function getPayload(): array
    {
        return $this->payload;
    }
}
