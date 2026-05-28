<?php

declare(strict_types=1);

namespace App\Service;

use RuntimeException;

final class EventProcessor
{
    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function process(array $payload): array
    {
        if (true === ($payload['simulate_failure'] ?? false)) {
            throw new RuntimeException('Echec simule du traitement demande par le payload.');
        }

        $encodedPayload = json_encode($payload, JSON_THROW_ON_ERROR);

        return [
            'payload_checksum' => hash('sha256', $encodedPayload),
            'field_count' => count($payload),
            'processed' => true,
        ];
    }
}
