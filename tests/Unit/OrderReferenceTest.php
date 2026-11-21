<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Unit;

use Qasimha\WooCommerce\OrderMeta;
use Qasimha\WooCommerce\OrderReference;
use Qasimha\WooCommerce\Tests\Support\PluginTestCase;
use WC_Order;

final class OrderReferenceTest extends PluginTestCase
{
    public function testFirstAttemptIsTheOrderNumberAndRetriesAddASuffix(): void
    {
        $order = new WC_Order(1001, 'WC-1001');

        self::assertSame('WC-1001', OrderReference::next($order));
        self::assertSame(1, $order->get_meta(OrderMeta::ATTEMPT));
        self::assertSame('WC-1001-2', OrderReference::next($order));
        self::assertSame('WC-1001-3', OrderReference::next($order));
        self::assertSame(3, $order->get_meta(OrderMeta::ATTEMPT));
        self::assertSame('WC-1001-3', $order->get_meta(OrderMeta::REFERENCE));
    }

    public function testFallsBackToTheOrderIdWhenTheNumberIsBlank(): void
    {
        self::assertSame('5', OrderReference::next(new WC_Order(5, ' ')));
    }

    public function testWhitespaceInTheNumberIsRemoved(): void
    {
        self::assertSame('INV1001', OrderReference::next(new WC_Order(6, 'INV 1001')));
    }
}
