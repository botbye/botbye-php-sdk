<?php

declare(strict_types=1);

namespace Botbye\Protection\Model;

use DateTimeInterface;

/**
 * Combined Level 1+2: Bot validation + risk scoring in a single call.
 * Use when there is no separate proxy layer.
 *
 * Wire type discriminator: "full"
 */
final class BotbyeFullEvent implements BotbyeEvent
{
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
        public readonly string $token,
        public readonly array $headers,
        public readonly BotbyeUserInfo $user,
        public readonly string $eventType,
        public readonly EventStatus $eventStatus,
        public readonly ?string $requestMethod = null,
        public readonly ?string $requestUri = null,
        public readonly array $customFields = [],
        public readonly ?string $eventId = null,
        public readonly ?DateTimeInterface $occurredAt = null,
    ) {
    }

    public function getType(): string
    {
        return 'full';
    }

    public function getUrlToken(): ?string
    {
        return $this->token !== '' ? $this->token : null;
    }

    public function jsonSerialize(): array
    {
        $request = [
            'ip' => $this->ip,
            'token' => $this->token,
            'headers' => empty($this->headers) ? (object)[] : $this->headers,
        ];
        if ($this->requestMethod !== null) {
            $request['request_method'] = $this->requestMethod;
        }
        if ($this->requestUri !== null) {
            $request['request_uri'] = $this->requestUri;
        }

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

        return [
            'type' => 'full',
            'request' => $request,
            'event' => $event,
            'user' => $this->user,
            'config' => ['bypass_bot_validation' => false],
            'custom_fields' => empty($this->customFields) ? (object)[] : $this->customFields,
        ];
    }
}
