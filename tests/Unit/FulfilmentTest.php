<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Unit;

use Qasimha\WooCommerce\Fulfilment;
use Qasimha\WooCommerce\OrderMeta;
use Qasimha\WooCommerce\Tests\Support\PluginTestCase;
use WP_Error;

final class FulfilmentTest extends PluginTestCase
{
    private function fulfilment(): Fulfilment
    {
        return new Fulfilment($this->clients(), $this->logger());
    }

    public function testCompletionReportsFulfilmentOnce(): void
    {
        $this->http->envelope(200, 'OK', ['id' => 'ord-1', 'status' => 'FullyFulfilled', 'fulfilledAmount' => 1298.35], true, 'u-f');
        $order = $this->linked($this->order())->set_status('completed');
        $fulfilment = $this->fulfilment();

        $fulfilment->on_completed(1001);
        $fulfilment->on_completed(1001);

        self::assertCount(1, $this->http->requests);
        self::assertSame('/api/v1/merchant/orders/ord-1/fulfill', $this->http->lastPath());
        self::assertSame(['shippedAmount' => 1298.35], $this->http->lastJson());
        self::assertNotSame('', $order->get_meta(OrderMeta::FULFILLED_AT));
        self::assertStringContainsString('FullyFulfilled', implode("\n", $order->notes));
        self::assertStringContainsString('u-f', implode("\n", $order->notes));
    }

    public function testAFulfilmentFailureIsNotedAndTriedAgainNextTime(): void
    {
        $this->http->envelope(400, 'INVALID_STATUS', null, false, 'u-x', 'Order is not in a fulfillable state');
        $this->http->envelope(200, 'OK', ['id' => 'ord-1', 'status' => 'FullyFulfilled']);
        $order = $this->linked($this->order())->set_status('completed');
        $fulfilment = $this->fulfilment();

        $fulfilment->on_completed(1001);

        self::assertSame('', $order->get_meta(OrderMeta::FULFILLED_AT));
        self::assertStringContainsString('Order is not in a fulfillable state', implode("\n", $order->notes));
        self::assertStringContainsString('INVALID_STATUS', implode("\n", $order->notes));

        $fulfilment->on_completed(1001);

        self::assertCount(2, $this->http->requests);
        self::assertNotSame('', $order->get_meta(OrderMeta::FULFILLED_AT));
    }

    public function testOrdersPaidAnotherWayAreIgnored(): void
    {
        $order = $this->linked($this->order())->set_status('completed')->set_payment_method('cod');

        $this->fulfilment()->on_completed($order->get_id());

        self::assertSame([], $this->http->requests);
    }

    public function testRefundAmountExceededIsShownVerbatim(): void
    {
        $message = 'Refund amount exceeds the refundable amount (324.59)';
        $this->http->envelope(400, 'AMOUNT_EXCEEDED', null, false, 'u-r', $message);
        $order = $this->linked($this->order())->set_status('processing');

        $result = $this->fulfilment()->refund($order, 500.0, '');

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame($message, $result->get_error_message());
        self::assertStringContainsString($message, implode("\n", $order->notes));
        self::assertStringContainsString('AMOUNT_EXCEEDED', implode("\n", $order->notes));
    }

    public function testARefundIsSentWithTheAmountAndReason(): void
    {
        $this->http->envelope(200, 'OK', ['id' => 'ord-1', 'status' => 'PartiallyReversed', 'refundedAmount' => 50.0], true, 'u-ok');
        $order = $this->linked($this->order())->set_status('processing');

        $result = $this->fulfilment()->refund($order, 50.0, 'Damaged');

        self::assertTrue($result);
        self::assertSame('/api/v1/merchant/orders/ord-1/refund', $this->http->lastPath());
        self::assertSame(['amount' => 50.0, 'reason' => 'Damaged'], $this->http->lastJson());
        self::assertStringContainsString('50.00', implode("\n", $order->notes));
        self::assertStringContainsString('PartiallyReversed', implode("\n", $order->notes));
    }

    public function testARefundWithoutAQasimhaOrderIsRefused(): void
    {
        $result = $this->fulfilment()->refund($this->order(), 50.0, '');

        self::assertInstanceOf(WP_Error::class, $result);
        self::assertSame([], $this->http->requests);
    }

    public function testAZeroRefundIsRefused(): void
    {
        $order = $this->linked($this->order());

        self::assertInstanceOf(WP_Error::class, $this->fulfilment()->refund($order, 0.0, ''));
        self::assertSame([], $this->http->requests);
    }

    public function testCancellingAnUnpaidOrderCancelsAnOpenCheckout(): void
    {
        $this->http->envelope(200, 'OK', self::apiOrder(['status' => 'AwaitingCheckout']));
        $this->http->envelope(200, 'OK', ['id' => 'ord-1', 'status' => 'Cancelled'], true, 'u-c');
        $order = $this->linked($this->order())->set_status('cancelled');

        $this->fulfilment()->on_cancelled(1001);

        self::assertCount(2, $this->http->requests);
        self::assertSame('/api/v1/merchant/orders/ord-1/cancel', $this->http->lastPath());
        self::assertStringContainsString('Cancelled', implode("\n", $order->notes));
    }

    public function testCancellingDoesNotTouchAConfirmedQasimhaOrder(): void
    {
        $this->http->envelope(200, 'OK', self::apiOrder());
        $order = $this->linked($this->order())->set_status('cancelled');

        $this->fulfilment()->on_cancelled(1001);

        self::assertCount(1, $this->http->requests);
        self::assertSame([], $order->notes);
    }

    public function testCancellingAPaidOrderCallsNothing(): void
    {
        $order = $this->linked($this->order());
        $order->update_meta_data(OrderMeta::PAID_AT, '2026-09-25T09:00:00+00:00');
        $order->set_status('cancelled');

        $this->fulfilment()->on_cancelled(1001);

        self::assertSame([], $this->http->requests);
    }
}
