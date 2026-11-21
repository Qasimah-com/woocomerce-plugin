<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Unit;

use Qasimha\WooCommerce\Messages;
use Qasimha\WooCommerce\OrderMeta;
use Qasimha\WooCommerce\ReturnHandler;
use Qasimha\WooCommerce\Tests\Support\PluginTestCase;
use Qasimha\WooCommerce\Tests\Support\State;
use WC_Order;

final class ReturnHandlerTest extends PluginTestCase
{
    private const THANK_YOU = 'https://shop.example/checkout/order-received/1001/?key=wc_order_1001';
    private const CHECKOUT = 'https://shop.example/checkout/';
    private const CART = 'https://shop.example/cart/';

    private function handler(): ReturnHandler
    {
        return new ReturnHandler($this->clients(), $this->logger());
    }

    /** @return array<string, string> */
    private static function query(WC_Order $order, string $outcome = 'success', ?string $token = null): array
    {
        return [
            'qasimha_order' => (string) $order->get_id(),
            'qasimha_token' => $token ?? (string) $order->get_meta(OrderMeta::RETURN_TOKEN),
            'qasimha_outcome' => $outcome,
            'orderId' => 'ord-1',
            'orderReferenceId' => '1001',
            'status' => 'confirmed',
        ];
    }

    public function testConfirmedOrderIsMarkedPaidAndSentToTheThankYouPage(): void
    {
        $this->http->envelope(200, 'OK', self::apiOrder(), true, 'u-get');
        $order = $this->linked($this->order());

        $url = $this->handler()->handle(self::query($order));

        self::assertSame(self::THANK_YOU, $url);
        self::assertSame('processing', $order->get_status());
        self::assertSame('ord-1', $order->get_transaction_id());
        self::assertNotSame('', $order->get_meta(OrderMeta::PAID_AT));
        self::assertStringContainsString('via return', implode("\n", $order->notes));
        self::assertStringContainsString('u-get', implode("\n", $order->notes));
        self::assertSame('/api/v1/merchant/orders/ord-1', $this->http->lastPath());
        self::assertSame([], State::$notices);
    }

    public function testAWrongTokenChangesNothingAndCallsNoApi(): void
    {
        $order = $this->linked($this->order());

        $url = $this->handler()->handle(self::query($order, 'success', 'not-the-token'));

        self::assertSame(self::CHECKOUT, $url);
        self::assertSame([], $this->http->requests);
        self::assertSame('pending', $order->get_status());
        self::assertSame([Messages::not_completed()], State::noticeMessages('error'));
    }

    public function testAnUnknownOrderGoesBackToCheckout(): void
    {
        $url = $this->handler()->handle(['qasimha_order' => '999', 'qasimha_token' => 'x', 'qasimha_outcome' => 'success']);

        self::assertSame(self::CHECKOUT, $url);
        self::assertSame([], $this->http->requests);
    }

    public function testTheUrlAloneNeverMarksTheOrderPaid(): void
    {
        $this->http->envelope(200, 'OK', self::apiOrder(['status' => 'AwaitingCheckout']));
        $order = $this->linked($this->order());

        $url = $this->handler()->handle(self::query($order, 'success'));

        self::assertSame(self::CHECKOUT, $url);
        self::assertSame('pending', $order->get_status());
        self::assertSame([Messages::not_completed()], State::noticeMessages('error'));
        self::assertStringContainsString('AwaitingCheckout', implode("\n", $order->notes));
    }

    public function testCancelGoesBackToTheCartWithoutMutatingTheOrder(): void
    {
        $this->http->envelope(200, 'OK', self::apiOrder(['status' => 'AwaitingCheckout']));
        $order = $this->linked($this->order());

        $url = $this->handler()->handle(self::query($order, 'cancel'));

        self::assertSame(self::CART, $url);
        self::assertSame('pending', $order->get_status());
        self::assertSame([], $order->status_changes);
        self::assertSame([[Messages::cancelled(), 'notice']], State::$notices);
        self::assertStringContainsString('without paying', implode("\n", $order->notes));
    }

    public function testCancelStillHonoursAConfirmedOrder(): void
    {
        $this->http->envelope(200, 'OK', self::apiOrder());
        $order = $this->linked($this->order());

        $url = $this->handler()->handle(self::query($order, 'cancel'));

        self::assertSame(self::THANK_YOU, $url);
        self::assertSame('processing', $order->get_status());
    }

    public function testADeclinedOrderShowsTheOneDeclineLine(): void
    {
        $this->http->envelope(200, 'OK', self::apiOrder(['status' => 'Declined', 'declinedReason' => 'DBR too high']));
        $order = $this->linked($this->order());

        $url = $this->handler()->handle(self::query($order, 'failure'));

        self::assertSame(self::CHECKOUT, $url);
        self::assertSame('failed', $order->get_status());
        self::assertSame([Messages::declined()], State::noticeMessages());
        self::assertStringNotContainsString('DBR', implode("\n", State::noticeMessages()) . implode("\n", $order->notes));
    }

    public function testATotalMismatchLeavesTheOrderPending(): void
    {
        $this->http->envelope(200, 'OK', self::apiOrder(['totalAmount' => 1298.34]));
        $order = $this->linked($this->order());

        $url = $this->handler()->handle(self::query($order));

        self::assertSame(self::CHECKOUT, $url);
        self::assertSame('pending', $order->get_status());
        self::assertSame([Messages::not_completed()], State::noticeMessages('error'));
    }

    public function testAReferenceMismatchLeavesTheOrderPending(): void
    {
        $this->http->envelope(200, 'OK', self::apiOrder(['orderReferenceId' => '1001-1']));
        $order = $this->linked($this->order());

        $url = $this->handler()->handle(self::query($order));

        self::assertSame(self::CHECKOUT, $url);
        self::assertSame('pending', $order->get_status());
    }

    public function testAnApiFailureLeavesTheOrderPending(): void
    {
        $this->http->envelope(500, 'INTERNAL_ERROR', null, false);
        $order = $this->linked($this->order());

        $url = $this->handler()->handle(self::query($order));

        self::assertSame(self::CHECKOUT, $url);
        self::assertSame('pending', $order->get_status());
        self::assertSame([Messages::not_completed()], State::noticeMessages('error'));
    }

    public function testAnOrderWithoutAQasimhaIdIsNotCompleted(): void
    {
        $order = $this->order();
        $order->update_meta_data(OrderMeta::RETURN_TOKEN, 'tok-1');
        $order->save();

        $url = $this->handler()->handle(self::query($order));

        self::assertSame(self::CHECKOUT, $url);
        self::assertSame([], $this->http->requests);
        self::assertSame('pending', $order->get_status());
    }

    public function testAnAlreadyPaidOrderSkipsTheApi(): void
    {
        $order = $this->linked($this->order())->set_status('processing');

        $url = $this->handler()->handle(self::query($order));

        self::assertSame(self::THANK_YOU, $url);
        self::assertSame([], $this->http->requests);
    }
}
