<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use LogicException;
use PHPUnit\Framework\TestCase;
use Qasimha\Client;
use Qasimha\Config;
use Qasimha\Environment;
use Qasimha\Exception\ConfigurationException;
use Qasimha\Http\CurlTransport;
use Qasimha\Http\Psr18Transport;
use Qasimha\Tests\Support\FakeHttpClient;
use Qasimha\Version;

final class ConfigTest extends TestCase
{
    public function testInfersTheEnvironmentFromTheKeyPrefix(): void
    {
        $sandbox = Config::fromApiKey('sk_test_abc');
        self::assertSame(Environment::Sandbox, $sandbox->environment);
        self::assertSame('https://api-uat.qasimha.com', $sandbox->baseUrl);

        $production = Config::fromApiKey('sk_live_abc');
        self::assertSame(Environment::Production, $production->environment);
        self::assertSame('https://api.qasimha.com', $production->baseUrl);
    }

    public function testDefaults(): void
    {
        $config = Config::fromApiKey('sk_test_abc');
        self::assertSame(30000, $config->timeoutMs);
        self::assertSame(2, $config->maxRetries);
        self::assertSame('en', $config->language);
        self::assertNull($config->webhookSecret());
        self::assertNull($config->userAgentSuffix);
        self::assertInstanceOf(CurlTransport::class, $config->transport);
    }

    /** @return iterable<string, array{0: string}> */
    public static function badKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'wrong prefix' => ['pk_test_abc'];
        yield 'no suffix' => ['sk_test_'];
        yield 'punctuation' => ['sk_live_abc-def'];
        yield 'whitespace' => ['sk_live_abc '];
    }

    /** @dataProvider badKeys */
    public function testRejectsMalformedKeys(string $key): void
    {
        $this->expectException(ConfigurationException::class);
        Config::fromApiKey($key);
    }

    public function testRejectsAnEnvironmentThatContradictsTheKey(): void
    {
        try {
            Config::fromApiKey('sk_live_abc', ['environment' => 'sandbox']);
            self::fail('expected ConfigurationException');
        } catch (ConfigurationException $exception) {
            self::assertStringContainsString('contradicts', $exception->getMessage());
        }

        $this->expectException(ConfigurationException::class);
        Config::fromApiKey('sk_test_abc', ['environment' => Environment::Production]);
    }

    public function testAcceptsAMatchingEnvironment(): void
    {
        self::assertSame(Environment::Production, Config::fromApiKey('sk_live_abc', ['environment' => 'PRODUCTION'])->environment);
        self::assertSame(Environment::Sandbox, Config::fromApiKey('sk_test_abc', ['environment' => Environment::Sandbox])->environment);
    }

    public function testRejectsAnUnknownEnvironment(): void
    {
        $this->expectException(ConfigurationException::class);
        Config::fromApiKey('sk_test_abc', ['environment' => 'staging']);
    }

    public function testBaseUrlOverrideSkipsThePrefixCheckButStillRequiresTls(): void
    {
        $config = Config::fromApiKey('sk_live_abc', ['environment' => 'sandbox', 'baseUrl' => 'https://dev.example/']);
        self::assertSame('https://dev.example', $config->baseUrl);
        self::assertSame(Environment::Sandbox, $config->environment);

        self::assertSame('http://localhost:8080', Config::fromApiKey('sk_test_abc', ['baseUrl' => 'http://localhost:8080'])->baseUrl);
        self::assertSame('http://127.0.0.1:9', Config::fromApiKey('sk_test_abc', ['baseUrl' => 'http://127.0.0.1:9/'])->baseUrl);

        $this->expectException(ConfigurationException::class);
        Config::fromApiKey('sk_test_abc', ['baseUrl' => 'http://merchant.example']);
    }

    /** @return iterable<string, array{0: array<string, mixed>}> */
    public static function badOptions(): iterable
    {
        yield 'timeout zero' => [['timeout' => 0]];
        yield 'timeout negative' => [['timeout' => -1]];
        yield 'retries negative' => [['maxRetries' => -1]];
        yield 'retries six' => [['maxRetries' => 6]];
        yield 'language' => [['language' => 'fr']];
        yield 'unknown option' => [['timeoutMs' => 5000]];
        yield 'relative base url' => [['baseUrl' => '/api']];
        yield 'base url with query' => [['baseUrl' => 'https://dev.example/?x=1']];
        yield 'empty webhook secret' => [['webhookSecret' => '']];
    }

    /**
     * @dataProvider badOptions
     * @param array<string, mixed> $options
     */
    public function testRejectsBadOptions(array $options): void
    {
        $this->expectException(ConfigurationException::class);
        Config::fromApiKey('sk_test_abc', $options);
    }

    public function testAcceptsTheBoundaries(): void
    {
        $config = Config::fromApiKey('sk_test_abc', ['maxRetries' => 5, 'timeout' => 1, 'language' => 'AR']);
        self::assertSame(5, $config->maxRetries);
        self::assertSame(1, $config->timeoutMs);
        self::assertSame('ar', $config->language);
        self::assertSame(0, Config::fromApiKey('sk_test_abc', ['maxRetries' => 0])->maxRetries);
    }

    public function testMasksTheKey(): void
    {
        self::assertSame('sk_live_…AbCd', Config::fromApiKey('sk_live_0123456789AbCd')->maskedKey());
        self::assertSame('sk_test_…xyz', Config::fromApiKey('sk_test_xyz')->maskedKey());
        self::assertSame('sk_live_…AbCd', Config::maskKey('sk_live_0123456789AbCd'));
    }

    public function testTheKeyAndSecretNeverLeakThroughDumpsOrSerialisation(): void
    {
        $config = Config::fromApiKey('sk_live_SuperSecretKey123', [
            'webhookSecret' => 'whsec_hidden',
            'publishableKey' => 'pk_live_PublicButNotForLogs789',
        ]);
        $client = new Client($config);

        ob_start();
        var_dump($config, $client);
        $dump = (string) ob_get_clean();
        self::assertStringNotContainsString('SuperSecretKey123', $dump);
        self::assertStringNotContainsString('whsec_hidden', $dump);
        self::assertStringNotContainsString('PublicButNotForLogs789', $dump);
        self::assertStringContainsString('sk_live_…y123', $dump);
        self::assertStringContainsString('pk_live_…s789', $dump);

        $encoded = json_encode($config, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('SuperSecretKey123', $encoded);
        self::assertStringNotContainsString('whsec_hidden', $encoded);
        self::assertStringNotContainsString('PublicButNotForLogs789', $encoded);

        $this->expectException(LogicException::class);
        serialize($client);
    }

    public function testAcceptsAPublishableKeyOfTheSameEnvironment(): void
    {
        $config = Config::fromApiKey('sk_test_abc', ['publishableKey' => 'pk_test_Widget99']);
        self::assertSame('pk_test_Widget99', $config->publishableKey());
        self::assertSame('pk_test_…et99', $config->maskedPublishableKey());
        self::assertSame('pk_test_Later1', $config->publishableKey('pk_test_Later1'), 'a per-call key wins');
        self::assertSame('pk_live_L1', Config::fromApiKey('sk_live_abc', ['publishableKey' => 'pk_live_L1'])->publishableKey());

        $without = Config::fromApiKey('sk_test_abc');
        self::assertNull($without->maskedPublishableKey());
        self::assertSame('pk_test_PerCall', $without->publishableKey('pk_test_PerCall'));
        $this->expectException(ConfigurationException::class);
        $without->publishableKey();
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function badPublishableKeys(): iterable
    {
        yield 'live key with a test secret' => ['sk_test_abc', 'pk_live_abc'];
        yield 'test key with a live secret' => ['sk_live_abc', 'pk_test_abc'];
        yield 'secret prefix' => ['sk_test_abc', 'sk_test_abc'];
        yield 'empty' => ['sk_test_abc', ''];
        yield 'no suffix' => ['sk_test_abc', 'pk_test_'];
        yield 'punctuation' => ['sk_test_abc', 'pk_test_abc-def'];
        yield 'whitespace' => ['sk_test_abc', 'pk_test_abc '];
    }

    /** @dataProvider badPublishableKeys */
    public function testRejectsAPublishableKeyThatIsMalformedOrOfTheOtherEnvironment(string $apiKey, string $publishableKey): void
    {
        try {
            Config::fromApiKey($apiKey, ['publishableKey' => $publishableKey]);
            self::fail('expected ConfigurationException at construction');
        } catch (ConfigurationException $exception) {
            self::assertStringContainsString('publishableKey', $exception->getMessage());
        }

        $this->expectException(ConfigurationException::class);
        Config::fromApiKey($apiKey)->publishableKey($publishableKey);
    }

    public function testTheEnvironmentMismatchNamesBothSides(): void
    {
        try {
            Config::fromApiKey('sk_test_abc', ['publishableKey' => 'pk_live_abc']);
            self::fail('expected ConfigurationException');
        } catch (ConfigurationException $exception) {
            self::assertStringContainsString('"production"', $exception->getMessage());
            self::assertStringContainsString('"sandbox"', $exception->getMessage());
        }
    }

    public function testUserAgentCarriesTheVersionRuntimeAndSuffix(): void
    {
        $plain = Config::fromApiKey('sk_test_abc')->userAgent();
        self::assertMatchesRegularExpression(
            '#^qasimha-sdk-php/' . preg_quote(Version::SDK, '#') . ' \(php/' . preg_quote(PHP_VERSION, '#') . '; [A-Za-z]+\)$#',
            $plain
        );

        $suffixed = Config::fromApiKey('sk_test_abc', ['userAgentSuffix' => "woocommerce/1.2.0\r\nX-Injected: 1"])->userAgent();
        self::assertSame($plain . ' woocommerce/1.2.0X-Injected: 1', $suffixed);
        self::assertStringNotContainsString("\n", $suffixed);
    }

    public function testInjectedPsr18ClientNeedsFactories(): void
    {
        $withFactories = Config::fromApiKey('sk_test_abc', ['httpClient' => new FakeHttpClient()]);
        self::assertInstanceOf(Psr18Transport::class, $withFactories->transport);

        $bare = $this->createStub(\Psr\Http\Client\ClientInterface::class);
        $this->expectException(ConfigurationException::class);
        Config::fromApiKey('sk_test_abc', ['httpClient' => $bare]);
    }

    public function testClientCreateShortcut(): void
    {
        $client = Client::create('sk_test_abc', ['language' => 'ar']);
        self::assertSame('ar', $client->config()->language);
        self::assertSame('sk_test_…abc', $client->maskedKey());
        self::assertSame($client->orders(), $client->orders());
    }
}
