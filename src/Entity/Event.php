<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\EventStatus;
use App\Repository\EventRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: EventRepository::class)]
#[ORM\Table(name: 'events')]
class Event
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $id;

    #[ORM\Column(length: 100)]
    private string $type;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $payload;

    #[ORM\Column(length: 20, enumType: EventStatus::class)]
    private EventStatus $status;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $result = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $processedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $error = null;

    /** @param array<string, mixed> $payload */
    public function __construct(string $id, string $type, array $payload)
    {
        $this->id = $id;
        $this->type = $type;
        $this->payload = $payload;
        $this->status = EventStatus::Pending;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): string
    {
        return $this->id;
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

    public function getStatus(): EventStatus
    {
        return $this->status;
    }

    /** @return array<string, mixed>|null */
    public function getResult(): ?array
    {
        return $this->result;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getProcessedAt(): ?DateTimeImmutable
    {
        return $this->processedAt;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function isProcessed(): bool
    {
        return EventStatus::Processed === $this->status;
    }

    /** @param array<string, mixed> $result */
    public function markProcessed(array $result): void
    {
        $this->status = EventStatus::Processed;
        $this->result = $result;
        $this->processedAt = new DateTimeImmutable();
        $this->error = null;
    }

    public function recordProcessingError(string $error): void
    {
        if (!$this->isProcessed()) {
            $this->error = $error;
        }
    }

    public function markFailed(string $error): void
    {
        if ($this->isProcessed()) {
            return;
        }

        $this->status = EventStatus::Failed;
        $this->error = $error;
    }
}
