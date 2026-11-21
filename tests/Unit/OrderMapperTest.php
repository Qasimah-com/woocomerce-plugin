<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Unit;

use Qasimha\Exception\ValidationException;
use Qasimha\Request\CreateSessionRequest;
use Qasimha\WooCommerce\OrderMapper;
use Qasimha\WooCommerce\Tests\Support\PluginTestCase;
use Qasimha\WooCommerce\Tests\Support\State;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;

final class OrderMapperTest extends PluginTestCase
{
    /** @return array{success: string, failure: string, cancel: string} */
    private static function urls(): array
    {
        $base = 'https://shop.example/wc-api/qasimha_return?qasimha_order=1001&qasimha_token=t&qasimha_outcome=';

        return ['success' => $base . 'success', 'failure' => $base . 'failure', 'cancel' => $base . 'cancel'];
    }

    public function testThreeLineOrderWithTaxShippingAndCouponHoldsBothIdentities(): void
    {
        $request = OrderMapper::to_session_request($this->order(), '1001', self::urls());

        $body = CreateSessionRequest::fromArray($request)->toArray();

        self::assertSame(1298.35, $body['totalAmount']);
        self::assertSame(169.35, $body['taxAmount']);
        self::assertSame(25.0, $body['shippingAmount']);
        self::assertSame(50.0, $body['discountAmount']);
        self::assertCount(3, $body['items']);

        $sum = 0.0;
        foreach ($body['items'] as $item) {
            self::assertEqualsWithDelta($item['quantity'] * $item['unitPrice'] - $item['discountAmount'], $item['totalAmount'], 0.001);
            $sum += $item['totalAmount'];
        }
        self::assertEqualsWithDelta(1298.35, $sum + $body['taxAmount'] + $body['shippingAmount'] - $body['discountAmount'], 0.001);

        $cable = $body['items'][1];
        self::assertSame('12', $cable['referenceId']);
        self::assertSame('SKU-2', $cable['sku']);
        self::assertSame('physical', $cable['type']);
        self::assertSame(3, $cable['quantity']);
        self::assertSame(45.0, $cable['unitPrice']);
        self::assertSame(135.0, $cable['totalAmount']);
        self::assertSame(0.0, $cable['discountAmount']);
        self::assertSame(20.25, $cable['taxAmount']);
        self::assertSame('digital', $body['items'][2]['type']);
        self::assertSame('https://shop.example/media/501.jpg', $body['items'][0]['imageUrl']);
        self::assertNull($body['items'][1]['imageUrl']);

        self::assertSame('1001', $body['orderReferenceId']);
        self::assertSame('SAR', $body['currencyCode']);
        self::assertSame('SA', $body['countryCode']);
        self::assertSame('Demo Store - order 1001', $body['description']);
        self::assertSame('pay_by_instalments', $body['paymentType']);
        self::assertSame(4, $body['instalments']);
        self::assertSame([
            'firstName' => 'Noura',
            'lastName' => 'Al-Shammari',
            'phoneNumber' => '+966512349999',
            'email' => 'cart-shopper@qasimha.test',
            'nationalId' => null,
        ], $body['consumer']);
        self::assertSame('Olaya St 12', $body['shippingAddress']['line1']);
        self::assertSame('Apt 4', $body['shippingAddress']['line2']);
        self::assertSame('12211', $body['shippingAddress']['postalCode']);
        self::assertSame('SA', $body['shippingAddress']['countryCode']);
        self::assertNull($body['shippingAddress']['phoneNumber']);
        self::assertSame('King Fahd Rd', $body['billingAddress']['line1']);
        self::assertSame('+966512349999', $body['billingAddress']['phoneNumber']);
        self::assertSame(self::urls(), $body['merchantUrl']);
        self::assertFalse($body['riskAssessment']['orderIsDigital']);
        self::assertArrayNotHasKey('merchantId', $body);
    }

    public function testUnitPriceRoundingResidualGoesIntoTheItemDiscount(): void
    {
        $order = $this->plainOrder(2001, '100.00');
        $order->add_item((new WC_Order_Item_Product(1))->set_name('Trio')->set_product(new WC_Product(21))
            ->set_quantity(3)->set_subtotal('100.00')->set_total('100.00'));

        $request = OrderMapper::to_session_request($order, '2001', self::urls());
        CreateSessionRequest::fromArray($request);

        $item = $request['items'][0];
        self::assertSame(33.34, $item['unitPrice']);
        self::assertSame(0.02, $item['discountAmount']);
        self::assertSame(100.0, $item['totalAmount']);
        self::assertSame(0.0, $request['taxAmount']);
        self::assertSame(0.0, $request['discountAmount']);
    }

    public function testPositiveFeesBecomeDigitalItemsAndNegativeFeesDiscounts(): void
    {
        $order = $this->order();
        $order->add_item($this->feeItem(9, 'Gift wrap', '10.00', '1.50'));
        $order->add_item($this->feeItem(10, 'Loyalty credit', '-20.00'));
        $order->set_total('1289.85');

        $request = OrderMapper::to_session_request($order, '1001', self::urls());
        CreateSessionRequest::fromArray($request);

        self::assertCount(4, $request['items']);
        $fee = $request['items'][3];
        self::assertSame('fee-9', $fee['referenceId']);
        self::assertSame('digital', $fee['type']);
        self::assertSame(10.0, $fee['unitPrice']);
        self::assertSame(10.0, $fee['totalAmount']);
        self::assertSame(1.5, $fee['taxAmount']);
        self::assertSame(70.0, $request['discountAmount']);
        self::assertSame(170.85, $request['taxAmount']);
        self::assertSame(1289.85, $request['totalAmount']);
    }

    public function testUnreconcilableTotalsAreRefusedBeforeSending(): void
    {
        $order = $this->order()->set_total('1000.00');

        try {
            OrderMapper::to_session_request($order, '1001', self::urls());
            self::fail('expected ValidationException');
        } catch (ValidationException $exception) {
            self::assertStringContainsString('do not reconcile', (string) $exception->fieldMessage('TaxAmount'));
        }
    }

    public function testAnOrderWithoutLinesIsRefused(): void
    {
        $this->expectException(ValidationException::class);

        OrderMapper::to_session_request($this->plainOrder(3001, '0.00'), '3001', self::urls());
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function phones(): iterable
    {
        yield 'local mobile' => ['0512349999', '+966512349999'];
        yield 'bare mobile' => ['512349999', '+966512349999'];
        yield 'spaced international' => ['+966 51 234 9999', '+966512349999'];
        yield 'double zero prefix' => ['00966512349999', '+966512349999'];
        yield 'foreign number' => ['+44 1234 567890', '+441234567890'];
        yield 'empty' => ['', ''];
    }

    /** @dataProvider phones */
    public function testPhoneNormalisation(string $input, string $expected): void
    {
        self::assertSame($expected, OrderMapper::phone($input));
    }

    public function testBillingAddressIsUsedWhenThereIsNoShippingAddress(): void
    {
        $order = $this->order()->set_shipping([]);

        $request = OrderMapper::to_session_request($order, '1001', self::urls());

        self::assertSame('King Fahd Rd', $request['shippingAddress']['line1']);
        self::assertSame('+966512349999', $request['shippingAddress']['phoneNumber']);
    }

    public function testDigitalOnlyOrdersAndReturningCustomersAreFlagged(): void
    {
        State::$customer_order_counts[7] = 3;
        $order = $this->plainOrder(4001, '120.00')->set_customer_id(7);
        $order->add_item((new WC_Order_Item_Product(1))->set_name('Extended Warranty')
            ->set_product((new WC_Product(13))->set_virtual(true))->set_quantity(1)->set_subtotal('120.00')->set_total('120.00'));

        $request = OrderMapper::to_session_request($order, '4001', self::urls());

        self::assertSame(['orderIsDigital' => true, 'isExistingCustomer' => true, 'totalOrderCount' => 3], $request['riskAssessment']);
    }

    public function testEmptyEmailIsSentAsNull(): void
    {
        $order = $this->order();
        $billing = ['first_name' => 'Noura', 'last_name' => 'Al-Shammari', 'address_1' => 'King Fahd Rd', 'city' => 'Riyadh', 'country' => 'SA', 'phone' => '0512349999', 'email' => ' '];
        $order->set_billing($billing);

        $request = OrderMapper::to_session_request($order, '1001', self::urls());

        self::assertNull($request['consumer']['email']);
    }

    private function plainOrder(int $id, string $total): WC_Order
    {
        $order = new WC_Order($id);
        $order->set_total($total)->set_billing([
            'first_name' => 'Sara',
            'last_name' => 'Al-Otaibi',
            'address_1' => 'Tahlia St',
            'city' => 'Jeddah',
            'country' => 'SA',
            'phone' => '0555555555',
            'email' => 'sara@example.test',
        ]);

        return $order;
    }
}
