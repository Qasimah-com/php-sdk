<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use Qasimha\Exception\ValidationException;
use Qasimha\Request\CreateCheckoutLinkRequest;
use Qasimha\Request\CreatePosSessionRequest;
use Qasimha\Request\CreateQrSessionRequest;
use Qasimha\Request\CreateSessionRequest;
use Qasimha\Tests\Support\SdkTestCase;

final class MerchantUrlTest extends SdkTestCase
{
    private const SUCCESS = 'https://shop.example/qasimha/return?order=1001';
    private const FAILURE = 'https://shop.example/qasimha/return?order=1001&outcome=failed';
    private const CANCEL = 'https://shop.example/cart';

    /** @return iterable<string, array{0: string}> */
    public static function endpoints(): iterable
    {
        yield 'session' => ['session'];
        yield 'pos' => ['pos'];
        yield 'qr' => ['qr'];
        yield 'checkout link' => ['link'];
    }

    /**
     * @param array<string, mixed>|null $merchantUrl
     * @return array<string, mixed>
     */
    private static function request(string $endpoint, ?array $merchantUrl): array
    {
        $input = match ($endpoint) {
            'session' => self::basket('MU-1'),
            'pos' => [
                'orderReferenceId' => 'MU-POS', 'totalAmount' => 1154.00, 'items' => self::basket()['items'],
                'consumer' => ['firstName' => 'Noura', 'lastName' => 'Al-Shammari',
                    'phoneNumber' => '+966512349999', 'email' => 'noura@example.test'],
            ],
            'qr' => ['orderReferenceId' => 'MU-QR', 'totalAmount' => 1154.00, 'items' => self::basket()['items']],
            default => ['amount' => 250.00, 'channel' => 'Qr'],
        };
        if ($merchantUrl !== null) {
            $input['merchantUrl'] = $merchantUrl;
        }

        return $input;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private static function body(string $endpoint, array $input): array
    {
        return match ($endpoint) {
            'session' => CreateSessionRequest::fromArray($input)->toArray(),
            'pos' => CreatePosSessionRequest::fromArray($input)->toArray(),
            'qr' => CreateQrSessionRequest::fromArray($input)->toArray(),
            default => CreateCheckoutLinkRequest::fromArray($input)->toArray(),
        };
    }

    /** @param array<string, mixed> $merchantUrl */
    private static function assertRefused(string $endpoint, array $merchantUrl, string $field, string $fragment): void
    {
        try {
            self::body($endpoint, self::request($endpoint, $merchantUrl));
            self::fail(sprintf('%s: expected %s to be refused', $endpoint, $field));
        } catch (ValidationException $exception) {
            $message = $exception->fieldMessage($field);
            self::assertNotNull($message, $endpoint . ': ' . $exception->getMessage());
            self::assertStringContainsString($fragment, $message);
            self::assertNull($exception->httpStatus);
        }
    }

    /** @dataProvider endpoints */
    public function testValidUrlsAreSentOnEveryEndpoint(string $endpoint): void
    {
        $body = self::body($endpoint, self::request($endpoint, [
            'success' => self::SUCCESS,
            'failure' => self::FAILURE,
            'cancel' => self::CANCEL,
            'notification' => null,
        ]));

        self::assertSame(
            ['success' => self::SUCCESS, 'failure' => self::FAILURE, 'cancel' => self::CANCEL],
            $body['merchantUrl']
        );
    }

    /** @dataProvider endpoints */
    public function testAbsentOrEmptyMerchantUrlIsOmitted(string $endpoint): void
    {
        self::assertArrayNotHasKey('merchantUrl', self::body($endpoint, self::request($endpoint, null)));
        self::assertArrayNotHasKey('merchantUrl', self::body($endpoint, self::request($endpoint, [])));
        self::assertArrayNotHasKey(
            'merchantUrl',
            self::body($endpoint, self::request($endpoint, ['success' => null, 'failure' => '', 'notification' => null]))
        );
    }

    /** @dataProvider endpoints */
    public function testCancelIsOptional(string $endpoint): void
    {
        $body = self::body($endpoint, self::request($endpoint, ['success' => self::SUCCESS, 'failure' => self::FAILURE]));
        self::assertSame(['success' => self::SUCCESS, 'failure' => self::FAILURE], $body['merchantUrl']);

        self::assertRefused($endpoint, [
            'success' => self::SUCCESS, 'failure' => self::FAILURE, 'cancel' => 'cart',
        ], 'MerchantUrl.Cancel', 'absolute');
    }

    /** @dataProvider endpoints */
    public function testSuccessAndFailureAreRequiredTogether(string $endpoint): void
    {
        self::assertRefused($endpoint, ['success' => self::SUCCESS], 'MerchantUrl.Failure', 'required when success');
        self::assertRefused($endpoint, ['failure' => self::FAILURE], 'MerchantUrl.Success', 'required when failure');
        self::assertRefused(
            $endpoint,
            ['failure' => self::FAILURE, 'cancel' => self::CANCEL],
            'MerchantUrl.Success',
            'required when failure'
        );
    }

    /** @dataProvider endpoints */
    public function testCancelAloneIsRefused(string $endpoint): void
    {
        self::assertRefused($endpoint, ['cancel' => self::CANCEL], 'MerchantUrl.Success', 'required when cancel');
        self::assertRefused($endpoint, ['cancel' => self::CANCEL], 'MerchantUrl.Failure', 'required when cancel');
    }

    /** @dataProvider endpoints */
    public function testNotificationIsRejectedWhenSet(string $endpoint): void
    {
        self::assertRefused($endpoint, [
            'success' => self::SUCCESS, 'failure' => self::FAILURE, 'notification' => 'https://shop.example/hook',
        ], 'MerchantUrl.Notification', 'reserved');
        self::assertRefused($endpoint, [
            'success' => self::SUCCESS, 'failure' => self::FAILURE, 'notification' => '',
        ], 'MerchantUrl.Notification', 'reserved');
    }

    /** @return iterable<string, array{0: string}> */
    public static function acceptedUrls(): iterable
    {
        yield 'https' => ['https://shop.example/return'];
        yield 'https upper-case scheme' => ['HTTPS://shop.example/return'];
        yield 'https with port and query' => ['https://shop.example:8443/return?a=1&b=2'];
        yield 'http localhost' => ['http://localhost:3000/return'];
        yield 'http loopback' => ['http://127.0.0.1/return'];
        yield 'custom app scheme' => ['myshop://qasimha/return'];
        yield 'three-letter custom scheme' => ['app://return'];
        yield 'custom scheme without authority' => ['myshop:return'];
        yield 'exactly 1024 characters' => ['https://shop.example/' . str_repeat('a', 1024 - strlen('https://shop.example/'))];
    }

    /** @dataProvider acceptedUrls */
    public function testAcceptedUrlShapes(string $url): void
    {
        $body = self::body('session', self::request('session', ['success' => $url, 'failure' => $url]));
        self::assertSame($url, $body['merchantUrl']['success']);
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function refusedUrls(): iterable
    {
        yield 'http on a real host' => ['http://shop.example/return', 'http://'];
        yield 'http on a loopback-looking subdomain' => ['http://localhost.shop.example/return', 'http://'];
        yield 'relative path' => ['/qasimha/return', 'absolute'];
        yield 'scheme-relative' => ['//shop.example/return', 'absolute'];
        yield 'https without host' => ['https:///return', 'absolute'];
        yield 'fragment' => ['https://shop.example/return#done', 'fragment'];
        yield 'empty fragment' => ['https://shop.example/return#', 'fragment'];
        yield 'javascript' => ['javascript:alert(1)', 'custom app scheme'];
        yield 'javascript upper-case' => ['JavaScript:alert(1)', 'custom app scheme'];
        yield 'data' => ['data:text/html,hi', 'custom app scheme'];
        yield 'file' => ['file:///etc/hosts', 'custom app scheme'];
        yield 'blob' => ['blob:https://shop.example/x', 'custom app scheme'];
        yield 'vbscript' => ['vbscript:msgbox', 'custom app scheme'];
        yield 'two-letter scheme' => ['ab://return', 'custom app scheme'];
        yield 'whitespace' => ['https://shop.example/re turn', 'whitespace'];
        yield 'newline' => ["https://shop.example/return\n", 'whitespace'];
        yield 'too long' => ['https://shop.example/' . str_repeat('a', 1025 - strlen('https://shop.example/')), '1024'];
    }

    /** @dataProvider refusedUrls */
    public function testRefusedUrlShapesNameTheField(string $url, string $fragment): void
    {
        self::assertRefused('session', ['success' => $url, 'failure' => self::FAILURE], 'MerchantUrl.Success', $fragment);
        self::assertRefused('link', ['success' => self::SUCCESS, 'failure' => $url], 'MerchantUrl.Failure', $fragment);
    }

    public function testNonObjectAndNonStringValues(): void
    {
        self::assertRefused('session', ['success' => 12, 'failure' => self::FAILURE], 'MerchantUrl.Success', 'string');
        try {
            $input = self::request('qr', null);
            $input['merchantUrl'] = 'https://shop.example/return';
            CreateQrSessionRequest::fromArray($input);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame('must be an object', $exception->fieldMessage('MerchantUrl'));
        }
    }

    public function testOnlyKnownKeysAreSentAndNothingIsSentWhenRefused(): void
    {
        $this->http->json(201, self::envelope('SESSION_CREATED', self::sessionData()));
        $this->client()->checkout()->createSession(self::request('session', [
            'success' => self::SUCCESS, 'failure' => self::FAILURE, 'tracking' => 'x',
        ]));
        self::assertSame(
            ['success' => self::SUCCESS, 'failure' => self::FAILURE],
            $this->http->lastRequest()->json()['merchantUrl']
        );

        try {
            $this->client()->checkoutLinks()->create(self::request('link', ['success' => self::SUCCESS]));
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame('is required when success is given', $exception->fieldMessage('MerchantUrl.Failure'));
        }
        self::assertCount(1, $this->http->requests);
    }
}
