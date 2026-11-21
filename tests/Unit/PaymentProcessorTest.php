<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Unit;

use Qasimha\WooCommerce\Messages;
use Qasimha\WooCommerce\OrderMeta;
use Qasimha\WooCommerce\PaymentProcessor;
use Qasimha\WooCommerce\Settings;
use Qasimha\WooCommerce\Tests\Support\PluginTestCase;
use Qasimha\WooCommerce\Tests\Support\State;

final class PaymentProcessorTest extends PluginTestCase
{
    /** @param array<string, mixed> $overrides */
    private function processor(array $overrides = []): PaymentProcessor
    {
        $settings = $this->settings($overrides);

        return new PaymentProcessor($settings, $this->clients($settings), $this->logger());
    }

    public function testCreatesTheSessionStoresTheIdsAndRedirects(): void
    {
        $this->http->envelope(201, 'SESSION_CREATED', self::sessionData(), true, 'u-1');
        $order = $this->order();

        $result = $this->processor()->process($order);

        self::assertSame(['result' => 'success', 'redirect' => 'https://checkout.example/pay/ord-1'], $result);
        self::assertSame('ord-1', $order->get_meta(OrderMeta::ORDER_ID));
        self::assertSame('1001', $order->get_meta(OrderMeta::REFERENCE));
        self::assertSame(1, $order->get_meta(OrderMeta::ATTEMPT));
        self::assertSame(Settings::ENV_SANDBOX, $order->get_meta(OrderMeta::ENVIRONMENT));
        self::assertSame('https://checkout.example/pay/ord-1', $order->get_meta(OrderMeta::PAYMENT_URL));
        $token = (string) $order->get_meta(OrderMeta::RETURN_TOKEN);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $token);

        $body = $this->http->lastJson();
        self::assertSame('1001', $body['orderReferenceId']);
        self::assertSame(1298.35, $body['totalAmount']);
        $base = 'https://shop.example/wc-api/qasimha_return?qasimha_order=1001&qasimha_token=' . $token . '&qasimha_outcome=';
        self::assertSame(['success' => $base . 'success', 'failure' => $base . 'failure', 'cancel' => $base . 'cancel'], $body['merchantUrl']);

        $request = $this->http->last();
        self::assertSame('https://api-uat.qasimha.com/api/v1/pay/session/create', $request->url);
        self::assertSame(self::API_KEY, $request->headers['X-Api-Key']);
        self::assertSame('en', $request->headers['Accept-Language']);
        self::assertStringContainsString('woocommerce/0.1.0', $request->headers['User-Agent']);
        self::assertArrayHasKey('Idempotency-Key', $request->headers);

        self::assertCount(1, $order->notes);
        self::assertStringContainsString('ord-1', $order->notes[0]);
        self::assertStringContainsString('u-1', $order->notes[0]);
        self::assertSame('pending', $order->get_status());
        self::assertSame([], State::$notices);
        self::assertNotEmpty(State::$logs);
        foreach (State::$logs as $log) {
            self::assertStringNotContainsString(self::API_KEY, json_encode($log, JSON_THROW_ON_ERROR));
            self::assertStringNotContainsString('Noura', json_encode($log, JSON_THROW_ON_ERROR));
        }
    }

    public function testArabicShoppersGetArabicApiMessages(): void
    {
        State::$locale = 'ar_SA';
        $this->http->envelope(201, 'SESSION_CREATED', self::sessionData());

        $this->processor()->process($this->order());

        self::assertSame('ar', $this->http->last()->headers['Accept-Language']);
    }

    public function testADeclineShowsTheOneNeutralLineAndTheRetryUsesTheNextReference(): void
    {
        $this->http->envelope(422, 'ORDER_DECLINED', ['installmentId' => 'ord-d', 'paymentUrl' => null, 'status' => 'Declined'], false, 'u-d', 'Customer exceeded the credit limit');
        $this->http->envelope(201, 'SESSION_CREATED', self::sessionData('ord-2', 'https://checkout.example/pay/ord-2'), true, 'u-2');
        $order = $this->order();
        $processor = $this->processor();

        $first = $processor->process($order);

        self::assertSame(['result' => 'failure'], $first);
        self::assertSame('failed', $order->get_status());
        self::assertSame([Messages::declined()], State::noticeMessages());
        self::assertStringNotContainsString('credit limit', implode("\n", State::noticeMessages()));
        self::assertStringNotContainsString('credit limit', implode("\n", $order->notes));
        self::assertStringContainsString('ord-d', implode("\n", $order->notes));
        self::assertStringContainsString('u-d', implode("\n", $order->notes));
        self::assertSame('ord-d', $order->get_meta(OrderMeta::ORDER_ID));

        $second = $processor->process($order);

        self::assertSame('success', $second['result']);
        self::assertSame('https://checkout.example/pay/ord-2', $second['redirect']);
        self::assertSame('1001-2', $this->http->lastJson()['orderReferenceId']);
        self::assertSame('1001-2', $order->get_meta(OrderMeta::REFERENCE));
        self::assertSame(2, $order->get_meta(OrderMeta::ATTEMPT));
        self::assertSame('ord-2', $order->get_meta(OrderMeta::ORDER_ID));
    }

    public function testDuplicateReferenceRedirectsToTheExistingCheckout(): void
    {
        $this->http->envelope(
            409,
            'DUPLICATE_ORDER_REFERENCE',
            ['installmentId' => 'ord-existing', 'paymentUrl' => 'https://checkout.example/pay/ord-existing'],
            false,
            'u-dup',
            'Order reference already in use'
        );
        $order = $this->order();

        $result = $this->processor()->process($order);

        self::assertSame(['result' => 'success', 'redirect' => 'https://checkout.example/pay/ord-existing'], $result);
        self::assertSame('ord-existing', $order->get_meta(OrderMeta::ORDER_ID));
        self::assertSame([], State::$notices);
        self::assertStringContainsString('ord-existing', implode("\n", $order->notes));
    }

    public function testDuplicateWithoutAUrlFailsWithTheNeutralNotice(): void
    {
        $this->http->envelope(409, 'DUPLICATE_ORDER_REFERENCE', ['installmentId' => 'ord-existing', 'paymentUrl' => null], false);
        $order = $this->order();

        $result = $this->processor()->process($order);

        self::assertSame(['result' => 'failure'], $result);
        self::assertSame([Messages::not_completed()], State::noticeMessages('error'));
        self::assertSame('', $order->get_meta(OrderMeta::ORDER_ID));
    }

    public function testLocalValidationFailureNamesTheFieldInThePrivateNoteOnly(): void
    {
        $order = $this->order();
        $order->set_billing(['first_name' => 'Noura', 'last_name' => 'Al-Shammari', 'address_1' => 'King Fahd Rd', 'city' => 'Riyadh', 'country' => 'SA', 'phone' => '', 'email' => '']);

        $result = $this->processor()->process($order);

        self::assertSame(['result' => 'failure'], $result);
        self::assertSame([], $this->http->requests);
        self::assertStringContainsString('Consumer.PhoneNumber', implode("\n", $order->notes));
        self::assertSame([Messages::not_completed()], State::noticeMessages('error'));
        self::assertSame(1, $order->get_meta(OrderMeta::ATTEMPT));
    }

    public function testApiFailureLeavesTheOrderPendingWithANote(): void
    {
        $this->http->envelope(500, 'INTERNAL_ERROR', null, false, 'u-500', 'boom');
        $order = $this->order();

        $result = $this->processor()->process($order);

        self::assertSame(['result' => 'failure'], $result);
        self::assertSame('pending', $order->get_status());
        self::assertStringContainsString('INTERNAL_ERROR', implode("\n", $order->notes));
        self::assertStringContainsString('u-500', implode("\n", $order->notes));
        self::assertSame([Messages::not_completed()], State::noticeMessages('error'));
    }

    public function testASessionWithoutAPaymentUrlIsAFailure(): void
    {
        $this->http->envelope(201, 'SESSION_CREATED', self::sessionData('ord-3', null));

        $result = $this->processor()->process($this->order());

        self::assertSame(['result' => 'failure'], $result);
        self::assertSame([Messages::not_completed()], State::noticeMessages('error'));
    }

    public function testAnUnconfiguredGatewayIsUnavailable(): void
    {
        $result = $this->processor(['sandbox_secret_key' => ''])->process($this->order());

        self::assertSame(['result' => 'failure'], $result);
        self::assertSame([], $this->http->requests);
        self::assertSame([Messages::unavailable()], State::noticeMessages('error'));
    }

    public function testTheProductionKeyIsUsedInProduction(): void
    {
        $this->http->envelope(201, 'SESSION_CREATED', self::sessionData());
        $order = $this->order();

        $this->processor([
            'environment' => Settings::ENV_PRODUCTION,
            'production_secret_key' => $this->secrets->encrypt('sk_live_Live123'),
        ])->process($order);

        self::assertSame('sk_live_Live123', $this->http->last()->headers['X-Api-Key']);
        self::assertStringStartsWith('https://api.qasimha.com/', $this->http->last()->url);
        self::assertSame(Settings::ENV_PRODUCTION, $order->get_meta(OrderMeta::ENVIRONMENT));
    }
}
