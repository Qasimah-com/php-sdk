<?php

declare(strict_types=1);

namespace Qasimha\Tests\Support;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Qasimha\Client;
use Qasimha\Config;

abstract class SdkTestCase extends TestCase
{
    public const API_KEY = 'sk_test_Abc123Xyz9';
    public const SANDBOX_URL = 'https://api-uat.qasimha.com';

    protected FakeHttpClient $http;

    /** @var list<int> */
    protected array $sleeps = [];

    /** @var list<array{0: string, 1: string, 2: array<string, mixed>}> */
    protected array $logs = [];

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
        $this->sleeps = [];
        $this->logs = [];
    }

    /** @param array<string, mixed> $options */
    protected function client(array $options = [], string $apiKey = self::API_KEY): Client
    {
        $defaults = [
            'httpClient' => $this->http,
            'sleeper' => function (int $milliseconds): void {
                $this->sleeps[] = $milliseconds;
            },
            'logger' => function (string $level, string $message, array $fields): void {
                $this->logs[] = [$level, $message, $fields];
            },
        ];

        return new Client(Config::fromApiKey($apiKey, $options + $defaults));
    }

    /**
     * @param list<array{field: string, message: string}>|null $errors
     * @return array<string, mixed>
     */
    protected static function envelope(
        string $code,
        mixed $data,
        bool $success = true,
        ?array $errors = null,
        string $uuid = 'req-0001',
        string $message = 'ok'
    ): array {
        return [
            'success' => $success,
            'uuid' => $uuid,
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'errors' => $errors,
        ];
    }

    protected static function fixtureResponse(string $name, int $status = 200): ResponseInterface
    {
        $body = (string) file_get_contents(__DIR__ . '/../fixtures/' . $name);
        $factory = new Psr17Factory();

        return $factory->createResponse($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withBody($factory->createStream($body));
    }

    /** @return array<string, mixed> */
    protected static function fixture(string $name): array
    {
        $json = file_get_contents(__DIR__ . '/../fixtures/' . $name);
        if ($json === false) {
            throw new \RuntimeException('Missing fixture ' . $name);
        }
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Fixture is not an object: ' . $name);
        }
        $result = [];
        foreach ($decoded as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }

    /**
     * The three-line basket of the cart contract bench: 899 + 3×45 + 120 = 1154, +173.10 VAT,
     * +25 shipping, −50 discount = 1302.10.
     *
     * @return array<string, mixed>
     */
    protected static function basket(string $reference = 'CART-1'): array
    {
        return [
            'orderReferenceId' => $reference,
            'totalAmount' => 1302.10,
            'taxAmount' => 173.10,
            'shippingAmount' => 25.00,
            'discountAmount' => 50.00,
            'currencyCode' => 'SAR',
            'countryCode' => 'SA',
            'description' => 'Cart contract test',
            'paymentType' => 'pay_by_instalments',
            'instalments' => 4,
            'items' => [
                self::item('SKU-1', 'Wireless Headphones', 'physical', 1, 899.00),
                self::item('SKU-2', 'USB-C Cable', 'physical', 3, 45.00),
                self::item('SKU-3', 'Extended Warranty', 'digital', 1, 120.00),
            ],
            'consumer' => [
                'firstName' => 'Noura',
                'lastName' => 'Al-Shammari',
                'phoneNumber' => '+966512349999',
                'email' => 'cart-shopper@qasimha.test',
                'nationalId' => null,
            ],
            'shippingAddress' => [
                'firstName' => 'Noura',
                'lastName' => 'Al-Shammari',
                'line1' => 'King Fahd Rd',
                'line2' => null,
                'city' => 'Riyadh',
                'region' => 'Riyadh',
                'postalCode' => '12345',
                'countryCode' => 'SA',
                'phoneNumber' => '+966512349999',
            ],
            'billingAddress' => null,
            'riskAssessment' => null,
        ];
    }

    /** @return array<string, mixed> */
    protected static function item(string $reference, string $name, string $type, int $quantity, float $unitPrice): array
    {
        return [
            'referenceId' => $reference,
            'name' => $name,
            'type' => $type,
            'sku' => $reference,
            'quantity' => $quantity,
            'unitPrice' => $unitPrice,
            'totalAmount' => round($quantity * $unitPrice, 2),
            'taxAmount' => 0,
            'discountAmount' => 0,
            'imageUrl' => null,
        ];
    }

    /** @return array<string, mixed> */
    protected static function sessionData(string $orderId = 'ord-0001', ?string $status = 'New'): array
    {
        return [
            'installmentId' => $orderId,
            'providerSessionId' => 'sess-0001',
            'paymentUrl' => 'https://checkout.example/pay/' . $orderId,
            'status' => $status,
        ];
    }
}
