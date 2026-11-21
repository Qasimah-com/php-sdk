<?php

declare(strict_types=1);

namespace Qasimha\Tests\Unit;

use Qasimha\Config;
use Qasimha\Exception\AuthenticationException;
use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\RateLimitException;
use Qasimha\Exception\ValidationException;
use Qasimha\Model\Plan;
use Qasimha\Tests\Support\SdkTestCase;

final class CheckoutPlansTest extends SdkTestCase
{
    private const PUBLISHABLE_KEY = 'pk_test_Pub123Key9';

    public function testQuotesThePlansFromTheRecordedFixture(): void
    {
        $this->http->queue(self::fixtureResponse('widget-plans.json'));

        $quote = $this->client(['publishableKey' => self::PUBLISHABLE_KEY])->checkout()->getPlans(1200);

        $request = $this->http->lastRequest();
        self::assertSame('GET', $request->method);
        self::assertSame('/api/v1/widget/plans', $request->path());
        self::assertSame(['amount' => '1200.00', 'currency' => 'SAR', 'lang' => 'en'], $request->query());
        self::assertSame('', $request->body);

        self::assertSame('Cart API Test 260924075803', $quote->merchantName);
        self::assertSame('SAR', $quote->currency);
        self::assertSame(100.0, $quote->minAmount);
        self::assertSame(4000.0, $quote->maxAmount);
        self::assertSame('76eeb42b-b7b1-4bc7-9395-dae97215584e', $quote->requestId);
        self::assertFalse($quote->replayed);
        self::assertSame(100, $quote->raw['minAmount']);
        self::assertCount(3, $quote->plans);
        self::assertSame([2, 3, 4], array_map(static fn (Plan $plan): ?int => $plan->instalments, $quote->plans));

        $plan = $quote->plans[1];
        self::assertSame('monthly', $plan->frequency);
        self::assertSame(409.58, $plan->instalmentAmount);
        self::assertSame(409.58, $plan->firstInstalmentAmount);
        self::assertSame(409.59, $plan->lastInstalmentAmount);
        self::assertSame(28.75, $plan->feesIncludingVat);
        self::assertSame(1228.75, $plan->totalPayable);
        self::assertTrue($plan->shariaCompliant);
        self::assertSame(3, $plan->raw['instalments']);
    }

    public function testThePublishableKeyReplacesTheSecretKeyOnThatRequestOnly(): void
    {
        $this->http->queue(self::fixtureResponse('widget-plans.json'));
        $this->http->json(200, self::envelope('SUCCESS', ['all' => 1]));
        $client = $this->client(['publishableKey' => self::PUBLISHABLE_KEY, 'language' => 'ar']);

        $client->checkout()->getPlans('1302.10');
        $plans = $this->http->lastRequest();
        self::assertSame(self::PUBLISHABLE_KEY, $plans->header('X-Public-Key'));
        self::assertFalse($plans->hasHeader('X-Api-Key'));
        self::assertStringNotContainsString(self::API_KEY, json_encode($plans->headers, JSON_THROW_ON_ERROR));
        self::assertSame('application/json', $plans->header('Accept'));
        self::assertSame('ar', $plans->header('Accept-Language'));
        self::assertSame($client->config()->userAgent(), $plans->header('User-Agent'));
        self::assertFalse($plans->hasHeader('Idempotency-Key'));
        self::assertSame(['amount' => '1302.10', 'currency' => 'SAR', 'lang' => 'ar'], $plans->query());

        $client->orders()->counts();
        $counts = $this->http->lastRequest();
        self::assertSame(self::API_KEY, $counts->header('X-Api-Key'));
        self::assertFalse($counts->hasHeader('X-Public-Key'));
    }

    public function testTheKeyAndLanguageMayBeGivenPerCall(): void
    {
        $this->http->queue(self::fixtureResponse('widget-plans.json'));
        $this->http->queue(self::fixtureResponse('widget-plans.json'));

        $this->client()->checkout()->getPlans(250.5, ['publishableKey' => 'pk_test_PerCall1', 'lang' => 'AR']);
        $request = $this->http->lastRequest();
        self::assertSame('pk_test_PerCall1', $request->header('X-Public-Key'));
        self::assertFalse($request->hasHeader('X-Api-Key'));
        self::assertSame(['amount' => '250.50', 'currency' => 'SAR', 'lang' => 'ar'], $request->query());

        $this->client(['publishableKey' => self::PUBLISHABLE_KEY])
            ->checkout()->getPlans(250, ['publishableKey' => 'pk_test_Override2']);
        self::assertSame('pk_test_Override2', $this->http->lastRequest()->header('X-Public-Key'));
    }

    public function testAnEmptyPlanListIsReturnedNotThrown(): void
    {
        $this->http->json(200, self::envelope('OK', [
            'merchantName' => 'Cart API Test', 'currency' => 'SAR', 'minAmount' => 100, 'maxAmount' => 4000, 'plans' => [],
        ], message: 'Plans quoted'));

        $quote = $this->client(['publishableKey' => self::PUBLISHABLE_KEY])->checkout()->getPlans(50);

        self::assertSame([], $quote->plans);
        self::assertSame(100.0, $quote->minAmount);
        self::assertSame(4000.0, $quote->maxAmount);
        self::assertSame('50.00', $this->http->lastRequest()->query()['amount']);
    }

    public function testAnUnknownPublishableKeyIsAnAuthenticationFailure(): void
    {
        $this->http->json(401, self::envelope('INVALID_PUBLIC_KEY', null, false, message: 'Unknown publishable key'));

        try {
            $this->client(['publishableKey' => self::PUBLISHABLE_KEY])->checkout()->getPlans(1200);
            self::fail('expected AuthenticationException');
        } catch (AuthenticationException $exception) {
            self::assertSame(401, $exception->httpStatus);
            self::assertSame('INVALID_PUBLIC_KEY', $exception->errorCode);
            self::assertSame('Unknown publishable key', $exception->getMessage());
        }
        self::assertCount(1, $this->http->requests, 'a 401 is not retried');
    }

    public function testARefusedAmountIsAValidationFailure(): void
    {
        $this->http->json(400, self::envelope(
            'INVALID_AMOUNT',
            null,
            false,
            [['field' => 'Amount', 'message' => 'must be positive']],
            message: 'Invalid amount'
        ));

        try {
            $this->client(['publishableKey' => self::PUBLISHABLE_KEY])->checkout()->getPlans(1200);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertSame(400, $exception->httpStatus);
            self::assertSame('INVALID_AMOUNT', $exception->errorCode);
            self::assertSame('must be positive', $exception->fieldMessage('Amount'));
        }
        self::assertCount(1, $this->http->requests);
    }

    public function testWithoutAPublishableKeyNothingIsSent(): void
    {
        try {
            $this->client()->checkout()->getPlans(1200);
            self::fail('expected ConfigurationException');
        } catch (ConfigurationException $exception) {
            self::assertStringContainsString('publishableKey', $exception->getMessage());
        }
        self::assertSame([], $this->http->requests);
        self::assertSame([], $this->logs);
    }

    /** @return iterable<string, array{0: string}> */
    public static function badPerCallKeys(): iterable
    {
        yield 'live key on a test client' => ['pk_live_Abc123'];
        yield 'secret key' => [self::API_KEY];
        yield 'empty' => [''];
        yield 'punctuation' => ['pk_test_abc-def'];
    }

    /** @dataProvider badPerCallKeys */
    public function testABadPerCallKeyIsRefusedBeforeSending(string $key): void
    {
        try {
            $this->client()->checkout()->getPlans(1200, ['publishableKey' => $key]);
            self::fail('expected ConfigurationException');
        } catch (ConfigurationException $exception) {
            self::assertStringContainsString('publishableKey', $exception->getMessage());
        }
        self::assertSame([], $this->http->requests);
    }

    /** @return iterable<string, array{0: float|int|string, 1: string}> */
    public static function badAmounts(): iterable
    {
        yield 'three decimals' => [1200.005, 'two decimal'];
        yield 'three decimals as a string' => ['1200.005', 'two decimal'];
        yield 'zero' => [0, 'greater than zero'];
        yield 'negative' => [-5, 'greater than zero'];
        yield 'not a number' => ['twelve', 'decimal number'];
    }

    /** @dataProvider badAmounts */
    public function testTheAmountIsCheckedLocally(float|int|string $amount, string $fragment): void
    {
        try {
            $this->client(['publishableKey' => self::PUBLISHABLE_KEY])->checkout()->getPlans($amount);
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertStringContainsString($fragment, (string) $exception->fieldMessage('Amount'));
            self::assertNull($exception->httpStatus);
        }
        self::assertSame([], $this->http->requests);
    }

    public function testAnUnknownLanguageIsRefused(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->client(['publishableKey' => self::PUBLISHABLE_KEY])->checkout()->getPlans(1200, ['lang' => 'fr']);
    }

    public function testRateLimitsAreRetriedLikeEveryGet(): void
    {
        $this->http->json(429, self::envelope('RATE_LIMITED', null, false), ['Retry-After' => '1']);
        $this->http->json(503, self::envelope('UNAVAILABLE', null, false));
        $this->http->queue(self::fixtureResponse('widget-plans.json'));

        $quote = $this->client(['publishableKey' => self::PUBLISHABLE_KEY, 'maxRetries' => 2])
            ->checkout()->getPlans(1200);

        self::assertCount(3, $quote->plans);
        self::assertCount(3, $this->http->requests);
        self::assertCount(2, $this->sleeps);
        self::assertSame(1000, $this->sleeps[0]);
        foreach ($this->http->requests as $request) {
            self::assertSame(self::PUBLISHABLE_KEY, $request->header('X-Public-Key'));
            self::assertFalse($request->hasHeader('X-Api-Key'));
        }
        self::assertSame(
            $this->http->requests[0]->header('X-Correlation-Id'),
            $this->http->requests[2]->header('X-Correlation-Id')
        );

        $this->http->json(429, self::envelope('RATE_LIMITED', null, false));
        try {
            $this->client(['publishableKey' => self::PUBLISHABLE_KEY, 'maxRetries' => 0])->checkout()->getPlans(1200);
            self::fail('expected RateLimitException');
        } catch (RateLimitException $exception) {
            self::assertSame(429, $exception->httpStatus);
        }
    }

    public function testThePublishableKeyIsMaskedAndNeverLogged(): void
    {
        $this->http->queue(self::fixtureResponse('widget-plans.json'));
        $client = $this->client(['publishableKey' => self::PUBLISHABLE_KEY]);

        $client->checkout()->getPlans(1200, ['lang' => 'ar']);

        self::assertSame('pk_test_…Key9', $client->config()->maskedPublishableKey());
        self::assertSame('pk_test_…Key9', Config::maskKey(self::PUBLISHABLE_KEY));

        self::assertCount(1, $this->logs);
        self::assertSame('/widget/plans', $this->logs[0][2]['path']);
        $serialised = json_encode($this->logs, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString(self::PUBLISHABLE_KEY, $serialised);
        self::assertStringNotContainsString(self::API_KEY, $serialised);
        self::assertStringNotContainsString('amount=', $serialised);

        ob_start();
        var_dump($client);
        $dump = (string) ob_get_clean();
        self::assertStringNotContainsString(self::PUBLISHABLE_KEY, $dump);
        self::assertStringContainsString('pk_test_…Key9', $dump);
    }
}
