<?php

declare(strict_types=1);

namespace Botbye\Protection\Model;

use DateTimeInterface;

/**
 * Level 2: Risk scoring (middleware, post-authentication).
 * Evaluates ATO/abuse risk using user context and event data.
 * Bot score comes from Level 1 result passed via botbyeResult.
 *
 * When botbyeResult is absent (no Level 1 proxy), bypass_bot_validation is set
 * to true automatically — the server skips bot engine with score 0.0.
 *
 * Wire type discriminator: "risk"
 */
final class BotbyeRiskScoringEvent implements BotbyeEvent
{
    public readonly bool $bypassBotValidation;

    /**
     * @param array<string, string> $headers     Flat header map (multi-values pre-joined with ", ")
     * @param array<string, string> $customFields
     * @param string|null $eventId Your id of the operation, 1 to 128 characters of `A-Z a-z 0-9 . _ : -`. An event
     *        with the same id, type (compared case-insensitively) and status, sent again for the same project, is
     *        evaluated and answered as usual but not counted in the metrics again while the server remembers the
     *        id: at least 24 hours. Any other value is refused.
     * @param DateTimeInterface|null $occurredAt When the operation happened, sent as epoch milliseconds. Omitted,
     *        the server uses the time it received the event. Up to 5 minutes ahead of that time the value is used
     *        as is; further ahead, the receive time is used instead. More than 24 hours in the past, the event is
     *        evaluated and answered but not counted in the metrics. More than 7 days in the past or more than
     *        1 day ahead, the request is refused.
     *
     * The SDK does not validate $eventId or $occurredAt. The server answers a request carrying a value it refuses
     * with HTTP 200, BLOCK and a non-null error (signal `evaluation_error`); the fail-open fallback does not apply.
     */
    public function __construct(
        public readonly string $ip,
        public readonly array $headers,
        public readonly BotbyeUserInfo $user,
        public readonly string $eventType,
        public readonly EventStatus $eventStatus,
        public readonly ?string $botbyeResult = null,
        public readonly array $customFields = [],
        public readonly ?string $eventId = null,
        public readonly ?DateTimeInterface $occurredAt = null,
    ) {
        $this->bypassBotValidation = $this->botbyeResult === null || $this->botbyeResult === '';
    }

    public function getType(): string
    {
        return 'risk';
    }

    public function getUrlToken(): ?string
    {
        return null;
    }

    public function jsonSerialize(): array
    {
        $event = [
            'type' => $this->eventType,
            'status' => $this->eventStatus->value,
        ];
        if ($this->eventId !== null) {
            $event['id'] = $this->eventId;
        }
        if ($this->occurredAt !== null) {
            $event['occurred_at'] = (string)($this->occurredAt->getTimestamp() * 1000 + (int)$this->occurredAt->format('v'));
        }

        $data = [
            'type' => 'risk',
            'request' => [
                'ip' => $this->ip,
                'headers' => empty($this->headers) ? (object)[] : $this->headers,
            ],
            'event' => $event,
            'user' => $this->user,
            'config' => ['bypass_bot_validation' => $this->bypassBotValidation],
            'custom_fields' => empty($this->customFields) ? (object)[] : $this->customFields,
        ];

        if (!$this->bypassBotValidation) {
            $data['botbye_result'] = $this->botbyeResult;
        }

        return $data;
    }
}
