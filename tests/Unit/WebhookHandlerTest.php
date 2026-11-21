<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Unit;

use Qasimha\WooCommerce\OrderMeta;
use Qasimha\WooCommerce\Settings;
use Qasimha\WooCommerce\Tests\Support\PluginTestCase;
use Qasimha\WooCommerce\Tests\Support\State;
use Qasimha\WooCommerce\WebhookHandler;
use WC_Order;

final class WebhookHandlerTest extends PluginTestCase
{
    private const V1_ORDER_ID = '9a2e6c4b-1111-4c2d-8a1f-000000000001';

    private function handler(?int $now = null, ?Settings $settings = null): WebhookHandler
    {
        $settings ??= $this->settings();

        return new WebhookHandler($settings, $this->clients($settings), $this->logger(), $now ?? (int) self::vectors()['nowWithinTolerance']);
    }

    /** An order that sent ORDER-1 for 1200.00, as the fixture bodies describe. */
    private function fixtureOrder(string $qasimhaOrderId = 'ord-1'): WC_Order
    {
        $order = $this->order(1001, 'ORDER-1')->set_total('1200.00');

        return $this->linked($order, $qasimhaOrderId, 'ORDER-1');
    }

    /** @return array<string, mixed> */
    private static function v(string $format): array
    {
        $entry = self::vectors()[$format];
        self::assertIsArray($entry);

        return $entry;
    }

    /**
     * Signs an ad-hoc body in the sha256= format with the fixture secret.
     *
     * @param array<string, mixed> $payload
     * @return array{0: string, 1: array<string, string>}
     */
    private static function signed(array $payload): array
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        $headers = [
            'X-Qasimha-Signature' => 'sha256=' . hash_hmac('sha256', $body, (string) self::vectors()['secret']),
            'X-Qasimha-Timestamp' => (string) self::vectors()['timestamp'],
            'X-Qasimha-Event-Id' => (string) $payload['eventId'],
            'X-Qasimha-Event' => (string) $payload['eventType'],
        ];

        return [$body, $headers];
    }

    /** @return array<string, mixed> */
    private static function payload(string $type, string $eventId, float $amount = 1200.0, string $status = 'Confirmed'): array
    {
        return [
            'eventId' => $eventId,
            'eventType' => $type,
            'orderReferenceId' => 'ORDER-1',
            'status' => $status,
            'amount' => $amount,
            'currency' => 'SAR',
            'occurredAt' => '2026-09-25T09:00:00Z',
        ];
    }

    public function testLegacyDeliveryConfirmsThePaidOrder(): void
    {
        $v0 = self::v('v0');
        $this->http->envelope(200, 'OK', self::apiOrder(['orderReferenceId' => 'ORDER-1', 'totalAmount' => 1200.0]));
        $order = $this->fixtureOrder();

        $response = $this->handler()->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(200, $response->status);
        self::assertSame(['received' => true, 'applied' => true], $response->body);
        self::assertSame('processing', $order->get_status());
        self::assertSame('ord-1', $order->get_transaction_id());
        self::assertStringContainsString('via webhook', implode("\n", $order->notes));
        self::assertSame('/api/v1/merchant/orders/ord-1', $this->http->lastPath());
        self::assertNotFalse(State::$transients[WebhookHandler::transient_key('evt_0123456789abcdef0123456789abcdef')] ?? false);
    }

    public function testADuplicateEventIdIsAcknowledgedWithoutReadingTheApi(): void
    {
        $v0 = self::v('v0');
        State::$transients[WebhookHandler::transient_key('evt_0123456789abcdef0123456789abcdef')] = time();
        $order = $this->fixtureOrder();

        $response = $this->handler()->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(200, $response->status);
        self::assertSame(['received' => true, 'applied' => false, 'duplicate' => true], $response->body);
        self::assertSame([], $this->http->requests);
        self::assertSame('pending', $order->get_status());
    }

    public function testABadSignatureIsRejected(): void
    {
        $v0 = self::v('v0');
        $headers = $v0['headers'];
        $headers['X-Qasimha-Signature'] = 'sha256=' . str_repeat('0', 64);
        $this->fixtureOrder();

        $response = $this->handler()->handle((string) $v0['body'], $headers);

        self::assertSame(401, $response->status);
        self::assertSame(['received' => false, 'error' => 'signature_signature_mismatch'], $response->body);
        self::assertSame([], $this->http->requests);
        self::assertSame([], State::$transients);
    }

    public function testAMissingSignatureHeaderIsRejected(): void
    {
        $v0 = self::v('v0');

        $response = $this->handler()->handle((string) $v0['body'], ['X-Qasimha-Event-Id' => 'evt_x']);

        self::assertSame(401, $response->status);
        self::assertSame('signature_missing_header', $response->body['error']);
    }

    public function testAStaleTimestampIsRejected(): void
    {
        $v1 = self::v('v1');
        $this->fixtureOrder(self::V1_ORDER_ID);

        $response = $this->handler((int) self::vectors()['nowOutsideTolerance'])->handle((string) $v1['body'], $v1['headers']);

        self::assertSame(401, $response->status);
        self::assertSame('signature_timestamp_outside_tolerance', $response->body['error']);
        self::assertSame([], $this->http->requests);
    }

    public function testAMissingWebhookSecretIsRejected(): void
    {
        $v0 = self::v('v0');

        $response = $this->handler(null, $this->settings(['webhook_secret' => '']))->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(401, $response->status);
        self::assertSame('webhook_secret_not_configured', $response->body['error']);
    }

    public function testAnInvalidJsonBodyIsA400(): void
    {
        $body = '{not json';
        $headers = ['X-Qasimha-Signature' => 'sha256=' . hash_hmac('sha256', $body, (string) self::vectors()['secret'])];

        $response = $this->handler()->handle($body, $headers);

        self::assertSame(400, $response->status);
        self::assertSame(['received' => false, 'error' => 'invalid_body'], $response->body);
    }

    public function testATimestampedDeliveryFindsTheOrderByQasimhaId(): void
    {
        $v1 = self::v('v1');
        $this->http->envelope(200, 'OK', self::apiOrder(['id' => self::V1_ORDER_ID, 'orderReferenceId' => 'ORDER-1', 'totalAmount' => 1200.0]));
        $order = $this->fixtureOrder(self::V1_ORDER_ID);

        $response = $this->handler()->handle((string) $v1['body'], $v1['headers']);

        self::assertSame(200, $response->status);
        self::assertTrue($response->body['applied']);
        self::assertSame('processing', $order->get_status());
        self::assertSame('/api/v1/merchant/orders/' . self::V1_ORDER_ID, $this->http->lastPath());
        self::assertNotFalse(State::$transients[WebhookHandler::transient_key('evt_1')] ?? false);
    }

    public function testARotatedSecretHeaderIsAccepted(): void
    {
        $v1 = self::v('v1');
        $headers = $v1['headers'];
        $headers['X-Qasimha-Signature'] = (string) $v1['rotated'];
        $this->http->envelope(200, 'OK', self::apiOrder(['id' => self::V1_ORDER_ID, 'orderReferenceId' => 'ORDER-1', 'totalAmount' => 1200.0]));
        $order = $this->fixtureOrder(self::V1_ORDER_ID);

        $response = $this->handler()->handle((string) $v1['body'], $headers);

        self::assertSame(200, $response->status);
        self::assertSame('processing', $order->get_status());
    }

    public function testAReversedEventAddsARefundNote(): void
    {
        [$body, $headers] = self::signed(self::payload('order.reversed', 'evt_r1', 200.0, 'PartiallyReversed'));
        $this->http->envelope(200, 'OK', self::apiOrder(['orderReferenceId' => 'ORDER-1', 'totalAmount' => 1200.0, 'status' => 'PartiallyReversed', 'refundedAmount' => 200.0]));
        $order = $this->fixtureOrder()->set_status('processing');

        $response = $this->handler()->handle($body, $headers);

        self::assertSame(200, $response->status);
        self::assertTrue($response->body['applied']);
        self::assertSame('processing', $order->get_status());
        self::assertStringContainsString('200.00', implode("\n", $order->notes));
        self::assertStringContainsString('evt_r1', implode("\n", $order->notes));
    }

    public function testAVoidedEventCancelsTheOrder(): void
    {
        [$body, $headers] = self::signed(self::payload('order.voided', 'evt_v1', 1200.0, 'Voided'));
        $this->http->envelope(200, 'OK', self::apiOrder(['orderReferenceId' => 'ORDER-1', 'totalAmount' => 1200.0, 'status' => 'Voided']));
        $order = $this->fixtureOrder()->set_status('processing');

        $response = $this->handler()->handle($body, $headers);

        self::assertSame(200, $response->status);
        self::assertTrue($response->body['applied']);
        self::assertSame('cancelled', $order->get_status());
        self::assertStringContainsString('order.voided', implode("\n", $order->notes));
    }

    public function testAnExpiredEventCancelsOnlyUnpaidOrders(): void
    {
        [$body, $headers] = self::signed(self::payload('order.expired', 'evt_e1', 1200.0, 'Expired'));
        $this->http->envelope(200, 'OK', self::apiOrder(['orderReferenceId' => 'ORDER-1', 'totalAmount' => 1200.0, 'status' => 'Expired']));
        $order = $this->fixtureOrder();

        $this->handler()->handle($body, $headers);

        self::assertSame('cancelled', $order->get_status());

        State::$transients = [];
        $this->http->envelope(200, 'OK', self::apiOrder(['orderReferenceId' => 'ORDER-1', 'totalAmount' => 1200.0, 'status' => 'Expired']));
        $paid = $this->fixtureOrder()->set_status('processing');

        $response = $this->handler()->handle($body, $headers);

        self::assertFalse($response->body['applied']);
        self::assertSame('processing', $paid->get_status());
    }

    public function testADeclinedEventFailsThePendingOrderWithoutAReason(): void
    {
        [$body, $headers] = self::signed(self::payload('order.declined', 'evt_d1', 1200.0, 'Declined'));
        $this->http->envelope(200, 'OK', self::apiOrder(['orderReferenceId' => 'ORDER-1', 'totalAmount' => 1200.0, 'status' => 'Declined', 'declinedReason' => 'DBR too high']));
        $order = $this->fixtureOrder();

        $response = $this->handler()->handle($body, $headers);

        self::assertTrue($response->body['applied']);
        self::assertSame('failed', $order->get_status());
        self::assertStringNotContainsString('DBR', implode("\n", $order->notes));
    }

    public function testAnUnknownOrderIsAcknowledged(): void
    {
        $v0 = self::v('v0');

        $response = $this->handler()->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(200, $response->status);
        self::assertSame(['received' => true, 'applied' => false, 'reason' => 'order_not_found'], $response->body);
        self::assertSame([], $this->http->requests);
        self::assertNotEmpty(State::$transients);
    }

    public function testAnApiLookupFailureAsksForARetry(): void
    {
        $v0 = self::v('v0');
        $this->http->envelope(503, 'UNAVAILABLE', null, false);
        $order = $this->fixtureOrder();

        $response = $this->handler()->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(503, $response->status);
        self::assertSame(['received' => false, 'error' => 'order_lookup_failed'], $response->body);
        self::assertSame([], State::$transients);
        self::assertSame('pending', $order->get_status());
    }

    public function testAConfirmedEventWithAMismatchedTotalDoesNotPay(): void
    {
        $v0 = self::v('v0');
        $this->http->envelope(200, 'OK', self::apiOrder(['orderReferenceId' => 'ORDER-1', 'totalAmount' => 1199.99]));
        $order = $this->fixtureOrder();

        $response = $this->handler()->handle((string) $v0['body'], $v0['headers']);

        self::assertSame(200, $response->status);
        self::assertSame(['received' => true, 'applied' => false], $response->body);
        self::assertSame('pending', $order->get_status());
    }

    public function testTheEventBodyIsNeverTrustedOverTheApi(): void
    {
        $v0 = self::v('v0');
        $this->http->envelope(200, 'OK', self::apiOrder(['orderReferenceId' => 'ORDER-1', 'totalAmount' => 1200.0, 'status' => 'AwaitingCheckout']));
        $order = $this->fixtureOrder();

        $response = $this->handler()->handle((string) $v0['body'], $v0['headers']);

        self::assertFalse($response->body['applied']);
        self::assertSame('pending', $order->get_status());
    }
}
