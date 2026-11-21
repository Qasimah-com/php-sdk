<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qasimha\Client;
use Qasimha\Config;
use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\ValidationException;
use Qasimha\Exception\WebhookSignatureException;
use Qasimha\Resource\Webhooks;

final class WebhookTest extends TestCase
{
    /** @var array<string, mixed> */
    private static array $vector;

    public static function setUpBeforeClass(): void
    {
        $json = (string) file_get_contents(__DIR__ . '/../fixtures/webhook-signature.json');
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::$vector = $decoded;
    }

    /** @return array<string, mixed> */
    private static function v(string $format): array
    {
        $entry = self::$vector[$format];
        self::assertIsArray($entry);

        return $entry;
    }

    private static function secret(): string
    {
        return (string) self::$vector['secret'];
    }

    private static function now(): int
    {
        return (int) self::$vector['nowWithinTolerance'];
    }

    private static function webhooks(?string $secret = null): Webhooks
    {
        return new Webhooks($secret);
    }

    public function testTheVectorsAreTheHmacOfTheFixtureBodies(): void
    {
        $v0 = self::v('v0');
        $v1 = self::v('v1');
        self::assertSame(
            'sha256=' . hash_hmac('sha256', (string) $v0['body'], self::secret()),
            $v0['signatureHeader']
        );
        self::assertSame(
            't=' . self::$vector['timestamp'] . ',v1=' . hash_hmac('sha256', self::$vector['timestamp'] . '.' . $v1['body'], self::secret()),
            $v1['signatureHeader']
        );
        self::assertSame('sha256=30babb40a6df2b6d212dc38bbeb7af79a6517cd037368354dd9e44eda1b9a092', $v0['signatureHeader']);
        self::assertSame(
            't=1758790800,v1=1eb16bb179f2c348a6e3d889fc70f71e9656aa50636e8d19de4de28cd03f337b',
            $v1['signatureHeader']
        );
    }

    public function testLegacyFormatConstructsTheEvent(): void
    {
        $v0 = self::v('v0');
        $headers = $v0['headers'];
        self::assertIsArray($headers);

        $event = self::webhooks(self::secret())->constructEvent((string) $v0['body'], $headers, null, ['now' => self::now()]);

        self::assertSame('evt_0123456789abcdef0123456789abcdef', $event->id);
        self::assertSame('order.completed', $event->type);
        self::assertNull($event->orderId);
        self::assertSame('ORDER-1', $event->orderReferenceId);
        self::assertSame('Confirmed', $event->status);
        self::assertSame(1200.0, $event->amount);
        self::assertSame('SAR', $event->currency);
        self::assertSame('2026-09-25T09:00:00Z', $event->occurredAt);
        self::assertNull($event->deliveryAttempt);
        self::assertSame('order.completed', $event->raw['eventType']);
    }

    public function testTimestampedFormatConstructsTheEvent(): void
    {
        $v1 = self::v('v1');
        $headers = $v1['headers'];
        self::assertIsArray($headers);
        $headers['X-Qasimha-Delivery-Attempt'] = '2';

        $event = self::webhooks()->constructEvent((string) $v1['body'], $headers, self::secret(), ['now' => self::now()]);

        self::assertSame('evt_1', $event->id);
        self::assertSame('order.confirmed', $event->type);
        self::assertSame('9a2e6c4b-1111-4c2d-8a1f-000000000001', $event->orderId);
        self::assertSame('ORDER-1', $event->orderReferenceId);
        self::assertSame('Confirmed', $event->status);
        self::assertSame(1200.0, $event->amount);
        self::assertSame('2026-09-25T09:00:00Z', $event->occurredAt);
        self::assertSame(2, $event->deliveryAttempt);
        self::assertSame('Confirmed', $event->raw['data']['order']['status']);
    }

    public function testRotatedSecretHeaderWithTwoSignaturesIsAccepted(): void
    {
        $v1 = self::v('v1');
        self::webhooks()->verifySignature((string) $v1['body'], (string) $v1['rotated'], self::secret(), ['now' => self::now()]);
        $this->addToAssertionCount(1);
    }

    public function testToleranceIsEnforcedInBothFormats(): void
    {
        $outside = (int) self::$vector['nowOutsideTolerance'];
        $v0 = self::v('v0');
        $v1 = self::v('v1');

        try {
            self::webhooks()->verifySignature((string) $v0['body'], (string) $v0['signatureHeader'], self::secret(), [
                'timestampHeader' => (string) $v0['timestampHeader'],
                'now' => $outside,
            ]);
            self::fail('expected WebhookSignatureException');
        } catch (WebhookSignatureException $exception) {
            self::assertSame(WebhookSignatureException::TIMESTAMP_OUTSIDE_TOLERANCE, $exception->reason);
        }

        try {
            self::webhooks()->verifySignature((string) $v1['body'], (string) $v1['signatureHeader'], self::secret(), ['now' => $outside]);
            self::fail('expected WebhookSignatureException');
        } catch (WebhookSignatureException $exception) {
            self::assertSame(WebhookSignatureException::TIMESTAMP_OUTSIDE_TOLERANCE, $exception->reason);
        }

        self::webhooks()->verifySignature((string) $v1['body'], (string) $v1['signatureHeader'], self::secret(), ['now' => $outside, 'tolerance' => 400]);
        self::webhooks()->verifySignature((string) $v0['body'], (string) $v0['signatureHeader'], self::secret(), ['now' => $outside]);
        $this->addToAssertionCount(2);
    }

    /** @return iterable<string, array{0: string|null, 1: string|null, 2: string}> */
    public static function badHeaders(): iterable
    {
        yield 'absent' => [null, null, WebhookSignatureException::MISSING_HEADER];
        yield 'blank' => ['  ', null, WebhookSignatureException::MISSING_HEADER];
        yield 'short hex' => ['sha256=abc', null, WebhookSignatureException::MALFORMED_HEADER];
        yield 'non hex' => ['sha256=' . str_repeat('z', 64), null, WebhookSignatureException::MALFORMED_HEADER];
        yield 'garbage' => ['signed-by-nobody', null, WebhookSignatureException::MALFORMED_HEADER];
        yield 'no v1' => ['t=1758790800', null, WebhookSignatureException::MALFORMED_HEADER];
        yield 'no t' => ['v1=' . str_repeat('a', 64), null, WebhookSignatureException::MALFORMED_HEADER];
        yield 'bad t' => ['t=yesterday,v1=' . str_repeat('a', 64), null, WebhookSignatureException::MALFORMED_HEADER];
        yield 'legacy with bad timestamp' => ['sha256=' . str_repeat('a', 64), 'noon', WebhookSignatureException::MALFORMED_HEADER];
        yield 'legacy mismatch' => ['sha256=' . str_repeat('a', 64), null, WebhookSignatureException::SIGNATURE_MISMATCH];
        yield 'timestamped mismatch' => ['t=1758790800,v1=' . str_repeat('a', 64), null, WebhookSignatureException::SIGNATURE_MISMATCH];
    }

    /** @dataProvider badHeaders */
    public function testFailuresCarryAReason(?string $signature, ?string $timestamp, string $reason): void
    {
        try {
            self::webhooks()->verifySignature((string) self::v('v0')['body'], $signature, self::secret(), [
                'timestampHeader' => $timestamp,
                'now' => self::now(),
            ]);
            self::fail('expected WebhookSignatureException');
        } catch (WebhookSignatureException $exception) {
            self::assertSame($reason, $exception->reason);
        }
    }

    public function testATamperedBodyIsAMismatchInBothFormats(): void
    {
        $v0 = self::v('v0');
        $v1 = self::v('v1');
        $tampered0 = str_replace('1200.00', '1.00', (string) $v0['body']);
        $tampered1 = str_replace('1200.00', '1.00', (string) $v1['body']);
        foreach ([[$tampered0, $v0['signatureHeader']], [$tampered1, $v1['signatureHeader']]] as [$body, $header]) {
            try {
                self::webhooks()->verifySignature($body, (string) $header, self::secret(), ['now' => self::now()]);
                self::fail('expected WebhookSignatureException');
            } catch (WebhookSignatureException $exception) {
                self::assertSame(WebhookSignatureException::SIGNATURE_MISMATCH, $exception->reason);
            }
        }
    }

    public function testComparisonIsConstantTime(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../src/Webhook/SignatureVerifier.php');
        self::assertSame(2, substr_count($source, 'hash_equals('));
        self::assertStringNotContainsString('=== $expected', $source);
        self::assertStringNotContainsString('$expected ===', $source);
        self::assertStringNotContainsString('== $expected', $source);

        $v0 = self::v('v0');
        self::webhooks()->verifySignature((string) $v0['body'], strtoupper((string) $v0['signatureHeader']), self::secret());
        $this->addToAssertionCount(1);
    }

    public function testHeaderShapesFromFrameworksAndServerGlobals(): void
    {
        $v1 = self::v('v1');
        $body = (string) $v1['body'];
        $signature = (string) $v1['signatureHeader'];
        $webhooks = self::webhooks(self::secret());
        $options = ['now' => self::now()];

        $laravel = ['x-qasimha-signature' => [$signature], 'x-qasimha-timestamp' => ['1758790800'], 'host' => ['shop.example']];
        self::assertSame('evt_1', $webhooks->constructEvent($body, $laravel, null, $options)->id);

        $server = ['HTTP_X_QASIMHA_SIGNATURE' => $signature, 'HTTP_X_QASIMHA_EVENT' => 'order.confirmed', 'REQUEST_METHOD' => 'POST'];
        self::assertSame('order.confirmed', $webhooks->constructEvent($body, $server, null, $options)->type);

        $short = ['signature' => $signature, 'timestamp' => '1758790800'];
        self::assertSame('ORDER-1', $webhooks->constructEvent($body, $short, null, $options)->orderReferenceId);

        $this->expectException(WebhookSignatureException::class);
        $webhooks->constructEvent($body, ['content-type' => 'application/json'], null, $options);
    }

    public function testEventIdAndTypeFallBackToHeaders(): void
    {
        $secret = self::secret();
        $body = '{"orderReferenceId":"X-1","status":"Confirmed"}';
        $headers = [
            'X-Qasimha-Signature' => 'sha256=' . hash_hmac('sha256', $body, $secret),
            'X-Qasimha-Event-Id' => 'evt_from_header',
            'X-Qasimha-Event' => 'order.completed',
        ];
        $event = self::webhooks($secret)->constructEvent($body, $headers);
        self::assertSame('evt_from_header', $event->id);
        self::assertSame('order.completed', $event->type);
        self::assertSame('X-1', $event->orderReferenceId);
        self::assertNull($event->amount);
    }

    public function testSecretResolution(): void
    {
        $v0 = self::v('v0');
        $headers = $v0['headers'];
        self::assertIsArray($headers);
        $body = (string) $v0['body'];

        $client = new Client(Config::fromApiKey('sk_test_abc', ['webhookSecret' => self::secret()]));
        self::assertSame('ORDER-1', $client->webhooks()->constructEvent($body, $headers, null, ['now' => self::now()])->orderReferenceId);

        try {
            $client->webhooks()->constructEvent($body, $headers, 'whsec_wrong', ['now' => self::now()]);
            self::fail('an explicit secret must win');
        } catch (WebhookSignatureException $exception) {
            self::assertSame(WebhookSignatureException::SIGNATURE_MISMATCH, $exception->reason);
        }

        $this->expectException(ConfigurationException::class);
        self::webhooks()->constructEvent($body, $headers);
    }

    public function testNegativeToleranceIsRefused(): void
    {
        $this->expectException(ConfigurationException::class);
        self::webhooks(self::secret())->verifySignature('{}', 'sha256=' . str_repeat('a', 64), null, ['tolerance' => -1]);
    }

    public function testAValidSignatureOverANonObjectBodyIsRefused(): void
    {
        $body = '[1,2,3]';
        $headers = ['X-Qasimha-Signature' => 'sha256=' . hash_hmac('sha256', $body, self::secret())];
        $this->expectException(ValidationException::class);
        self::webhooks(self::secret())->constructEvent($body, $headers);
    }
}
