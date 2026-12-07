<?php

namespace App\Domain\Monitoring\Delivery;

/**
 * Egy riasztás csatornafüggetlen alakja (a tulajdonos nyelvén): cím, szöveg,
 * link, az esemény kódja és a monitor főbb adatai. A Slack/Discord/Telegram
 * ebből szöveget épít, az általános webhook JSON-ban küldi.
 */
final readonly class AlertMessage
{
    public function __construct(
        public string $event,
        public string $title,
        public string $body,
        public string $url,
        public ?int $monitorId = null,
        public ?string $monitorName = null,
        public ?string $monitorTarget = null,
        public ?string $monitorStatus = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['event'],
            (string) $data['title'],
            (string) $data['body'],
            (string) $data['url'],
            isset($data['monitorId']) ? (int) $data['monitorId'] : null,
            $data['monitorName'] ?? null,
            $data['monitorTarget'] ?? null,
            $data['monitorStatus'] ?? null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * A többsoros, szöveges alak (Slack, Discord, Telegram).
     */
    public function text(): string
    {
        return "{$this->title}\n{$this->body}\n{$this->url}";
    }
}
