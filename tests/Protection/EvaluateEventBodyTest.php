<?php

declare(strict_types=1);

namespace Botbye\Tests\Protection;

use Botbye\Protection\BotbyeClient;
use Botbye\Protection\BotbyeConfig;
use Botbye\Protection\Model\BotbyeFullEvent;
use Botbye\Protection\Model\BotbyeRiskScoringEvent;
use Botbye\Protection\Model\BotbyeUserInfo;
use Botbye\Protection\Model\EventStatus;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

final class EvaluateEventBodyTest extends TestCase
{
    /** @var list<string> */
    private array $sentBodies = [];

    private string $flagFile;

    private BotbyeClient $client;

    protected function setUp(): void
    {
        $this->flagFile = sys_get_temp_dir() . '/botbye-php-sdk-test-' . bin2hex(random_bytes(8)) . '.flag';

        $request = $this->createStub(RequestInterface::class);
        $request->method('withHeader')->willReturnSelf();
        $request->method('withBody')->willReturnSelf();

        $requestFactory = $this->createStub(RequestFactoryInterface::class);
        $requestFactory->method('createRequest')->willReturn($request);

        $streamFactory = $this->createStub(StreamFactoryInterface::class);
        $streamFactory->method('createStream')->willReturnCallback(function (string $content): StreamInterface {
            $this->sentBodies[] = $content;

            return $this->createStub(StreamInterface::class);
        });

        $responseBody = $this->createStub(StreamInterface::class);
        $responseBody->method('__toString')->willReturn('{}');
        $response = $this->createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(200);
        $response->method('getBody')->willReturn($responseBody);

        $httpClient = $this->createStub(ClientInterface::class);
        $httpClient->method('sendRequest')->willReturn($response);

        $this->client = new BotbyeClient(
            new BotbyeConfig(serverKey: '00000000-0000-0000-0000-000000000000', initGuardFlagFile: $this->flagFile),
            $httpClient,
            $requestFactory,
            $streamFactory,
        );
    }

    protected function tearDown(): void
    {
        @unlink($this->flagFile);
        @unlink($this->flagFile . '.lock');
    }

    public function testRiskScoringEventCarriesItsIdAndOccurrenceTimeAsEpochMilliseconds(): void
    {
        $this->client->evaluate(new BotbyeRiskScoringEvent(
            ip: '188.57.14.206',
            headers: [],
            user: new BotbyeUserInfo(accountId: 'account-1'),
            eventType: 'DEPOSIT',
            eventStatus: EventStatus::SUCCESSFUL,
            eventId: 'tx-1',
            occurredAt: new DateTimeImmutable('2026-12-21T15:44:14.001999+00:00'),
        ));

        $this->assertStringContainsString(
            '"event":{"type":"DEPOSIT","status":"SUCCESSFUL","id":"tx-1","occurred_at":"1797867854001"}',
            $this->lastBody(),
        );
    }

    public function testFullEventCarriesItsIdAndOccurrenceTime(): void
    {
        $this->client->evaluate(new BotbyeFullEvent(
            ip: '188.57.14.206',
            token: 'token',
            headers: [],
            user: new BotbyeUserInfo(accountId: 'account-1'),
            eventType: 'WITHDRAWAL',
            eventStatus: EventStatus::ATTEMPTED,
            eventId: 'tx-2',
            occurredAt: new DateTimeImmutable('2026-12-21T18:44:14.001999+03:00'),
        ));

        $this->assertStringContainsString(
            '"event":{"type":"WITHDRAWAL","status":"ATTEMPTED","id":"tx-2","occurred_at":"1797867854001"}',
            $this->lastBody(),
        );
    }

    public function testEventWithoutThemSendsNeitherField(): void
    {
        $this->client->evaluate(new BotbyeRiskScoringEvent(
            ip: '188.57.14.206',
            headers: [],
            user: new BotbyeUserInfo(accountId: 'account-1'),
            eventType: 'LOGIN',
            eventStatus: EventStatus::SUCCESSFUL,
        ));
        $this->client->evaluate(new BotbyeFullEvent(
            ip: '188.57.14.206',
            token: 'token',
            headers: [],
            user: new BotbyeUserInfo(accountId: 'account-1'),
            eventType: 'LOGIN',
            eventStatus: EventStatus::FAILED,
        ));

        $bodies = array_slice($this->sentBodies, -2);
        $this->assertStringContainsString('"event":{"type":"LOGIN","status":"SUCCESSFUL"}', $bodies[0]);
        $this->assertStringContainsString('"event":{"type":"LOGIN","status":"FAILED"}', $bodies[1]);
    }

    public function testIdOutsideTheServerFormatIsSentAsIs(): void
    {
        $this->client->evaluate(new BotbyeRiskScoringEvent(
            ip: '188.57.14.206',
            headers: [],
            user: new BotbyeUserInfo(accountId: 'account-1'),
            eventType: 'DEPOSIT',
            eventStatus: EventStatus::SUCCESSFUL,
            eventId: 'tx/1',
        ));

        $this->assertSame('tx/1', json_decode($this->lastBody(), true)['event']['id']);
    }

    private function lastBody(): string
    {
        return $this->sentBodies[array_key_last($this->sentBodies)];
    }
}
