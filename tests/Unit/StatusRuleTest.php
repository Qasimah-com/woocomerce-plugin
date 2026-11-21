<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Unit;

use Qasimha\Model\Order;
use Qasimha\WooCommerce\StatusRule;
use Qasimha\WooCommerce\Tests\Support\PluginTestCase;

final class StatusRuleTest extends PluginTestCase
{
    /** @param array<string, mixed> $overrides */
    private static function model(array $overrides = []): Order
    {
        return Order::fromArray(self::apiOrder($overrides));
    }

    public function testConfirmedWithMatchingReferenceAndTotalIsPaid(): void
    {
        self::assertTrue(StatusRule::is_paid(self::model(), '1001', '1298.35'));
        self::assertTrue(StatusRule::is_paid(self::model(), '1001', 1298.35));
        self::assertTrue(StatusRule::is_paid(self::model(['totalAmount' => 1298.3500]), '1001', '1298.350'));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string, 2: string}> */
    public static function notPaid(): iterable
    {
        yield 'awaiting checkout' => [['status' => 'AwaitingCheckout'], '1001', '1298.35'];
        yield 'declined' => [['status' => 'Declined'], '1001', '1298.35'];
        yield 'fulfilled already' => [['status' => 'FullyFulfilled'], '1001', '1298.35'];
        yield 'no status' => [['status' => null], '1001', '1298.35'];
        yield 'reference differs' => [[], '1001-2', '1298.35'];
        yield 'reference empty' => [[], '', '1298.35'];
        yield 'reference case differs' => [['orderReferenceId' => 'wc-1001'], 'WC-1001', '1298.35'];
        yield 'one halala short' => [[], '1001', '1298.34'];
        yield 'one halala over' => [['totalAmount' => 1298.36], '1001', '1298.35'];
        yield 'no total' => [['totalAmount' => null], '1001', '1298.35'];
    }

    /**
     * @dataProvider notPaid
     * @param array<string, mixed> $overrides
     */
    public function testAnythingElseIsNotPaid(array $overrides, string $reference, string $total): void
    {
        self::assertFalse(StatusRule::is_paid(self::model($overrides), $reference, $total));
    }

    public function testIntegerStatusesFromTheApiAreNormalised(): void
    {
        self::assertTrue(StatusRule::is_paid(self::model(['status' => 5]), '1001', '1298.35'));
        self::assertFalse(StatusRule::is_paid(self::model(['status' => 12]), '1001', '1298.35'));
    }

    public function testStoreTotalsWithMoreThanTwoDecimalsAreRoundedFirst(): void
    {
        self::assertTrue(StatusRule::is_paid(self::model(), '1001', '1298.3499'));
        self::assertSame('1298.35', StatusRule::two_decimals(1298.3499));
        self::assertSame('0.00', StatusRule::two_decimals(''));
    }
}
