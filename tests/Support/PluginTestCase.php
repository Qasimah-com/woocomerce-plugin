<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Support;

use PHPUnit\Framework\TestCase;
use Qasimha\WooCommerce\ClientFactory;
use Qasimha\WooCommerce\Logger;
use Qasimha\WooCommerce\OrderMeta;
use Qasimha\WooCommerce\SecretStore;
use Qasimha\WooCommerce\Settings;
use WC_Order;
use WC_Order_Item_Fee;
use WC_Order_Item_Product;
use WC_Product;

abstract class PluginTestCase extends TestCase
{
    public const API_KEY = 'sk_test_Abc123Xyz9';
    public const WEBHOOK_SECRET = 'whsec_test_0123456789abcdef';
    public const PUBLISHABLE_KEY = 'pk_test_Widget123';

    protected FakeTransport $http;
    protected SecretStore $secrets;

    protected function setUp(): void
    {
        State::reset();
        $this->http = new FakeTransport();
        $this->secrets = SecretStore::from_wordpress();
    }

    /** @param array<string, mixed> $overrides */
    protected function options(array $overrides = []): array
    {
        return $overrides + [
            'enabled' => 'yes',
            'environment' => Settings::ENV_SANDBOX,
            'sandbox_secret_key' => $this->secrets->encrypt(self::API_KEY),
            'production_secret_key' => '',
            'publishable_key' => self::PUBLISHABLE_KEY,
            'webhook_secret' => $this->secrets->encrypt(self::WEBHOOK_SECRET),
            'title_en' => '',
            'title_ar' => '',
            'description_en' => '',
            'description_ar' => '',
            'min_amount' => '',
            'max_amount' => '',
            'widget_product' => 'yes',
            'widget_cart' => 'yes',
            'debug' => 'yes',
        ];
    }

    /** @param array<string, mixed> $overrides */
    protected function settings(array $overrides = []): Settings
    {
        $options = $this->options($overrides);
        State::$options[Settings::OPTION] = $options;

        return new Settings($options, $this->secrets);
    }

    protected function logger(): Logger
    {
        return new Logger(true);
    }

    /** @param array<string, mixed> $sdkOptions */
    protected function clients(?Settings $settings = null, array $sdkOptions = []): ClientFactory
    {
        return new ClientFactory($settings ?? $this->settings(), $this->logger(), $sdkOptions + [
            'transport' => $this->http,
            'sleeper' => static function (int $milliseconds): void {
            },
            'maxRetries' => 0,
        ]);
    }

    /**
     * The three-line basket: 899 + 3×45 + 120 = 1154 before a 50 coupon spread over the lines,
     * 15% VAT on the discounted lines and on 25 shipping. Total 1298.35, tax 169.35.
     */
    protected function order(int $id = 1001, ?string $number = null): WC_Order
    {
        $order = new WC_Order($id, $number);
        $order->set_total('1298.35')->set_shipping_total('25.00')->set_total_tax('169.35');
        $order->set_billing([
            'first_name' => 'Noura',
            'last_name' => 'Al-Shammari',
            'address_1' => 'King Fahd Rd',
            'address_2' => '',
            'city' => 'Riyadh',
            'state' => 'Riyadh',
            'postcode' => '12345',
            'country' => 'SA',
            'phone' => '0512349999',
            'email' => 'cart-shopper@qasimha.test',
        ]);
        $order->set_shipping([
            'first_name' => 'Noura',
            'last_name' => 'Al-Shammari',
            'address_1' => 'Olaya St 12',
            'address_2' => 'Apt 4',
            'city' => 'Riyadh',
            'state' => 'Riyadh',
            'postcode' => '12211',
            'country' => 'SA',
            'phone' => '',
        ]);

        $headphones = (new WC_Product(11))->set_sku('SKU-1')->set_image_id(501);
        $cable = (new WC_Product(12))->set_sku('SKU-2');
        $warranty = (new WC_Product(13))->set_sku('SKU-3')->set_virtual(true);

        $order->add_item((new WC_Order_Item_Product(1))->set_name('Wireless Headphones')->set_product($headphones)
            ->set_quantity(1)->set_subtotal('899.00')->set_total('860.05')->set_subtotal_tax('134.85')->set_total_tax('129.01'));
        $order->add_item((new WC_Order_Item_Product(2))->set_name('USB-C Cable')->set_product($cable)
            ->set_quantity(3)->set_subtotal('135.00')->set_total('129.15')->set_subtotal_tax('20.25')->set_total_tax('19.37'));
        $order->add_item((new WC_Order_Item_Product(3))->set_name('Extended Warranty')->set_product($warranty)
            ->set_quantity(1)->set_subtotal('120.00')->set_total('114.80')->set_subtotal_tax('18.00')->set_total_tax('17.22'));

        return $order;
    }

    protected function feeItem(int $id, string $name, string $total, string $tax = '0'): WC_Order_Item_Fee
    {
        return (new WC_Order_Item_Fee($id))->set_name($name)->set_total($total)->set_total_tax($tax);
    }

    /** Links an order to a Qasimha order the way process_payment would have. */
    protected function linked(WC_Order $order, string $qasimhaOrderId = 'ord-1', ?string $reference = null, string $token = 'tok-1'): WC_Order
    {
        $order->update_meta_data(OrderMeta::ORDER_ID, $qasimhaOrderId);
        $order->update_meta_data(OrderMeta::REFERENCE, $reference ?? $order->get_order_number());
        $order->update_meta_data(OrderMeta::ATTEMPT, 1);
        $order->update_meta_data(OrderMeta::RETURN_TOKEN, $token);
        $order->update_meta_data(OrderMeta::ENVIRONMENT, Settings::ENV_SANDBOX);
        $order->save();

        return $order;
    }

    /**
     * An order detail as the API returns it.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    protected static function apiOrder(array $overrides = []): array
    {
        return $overrides + [
            'id' => 'ord-1',
            'orderReferenceId' => '1001',
            'status' => 'Confirmed',
            'paymentType' => 0,
            'channel' => 0,
            'totalAmount' => 1298.35,
            'taxAmount' => 169.35,
            'shippingAmount' => 25.0,
            'discountAmount' => 50.0,
            'currencyCode' => 'SAR',
            'countryCode' => 'SA',
            'capturedAmount' => 0,
            'refundedAmount' => 0,
            'refundableAmount' => 324.59,
            'customer' => ['id' => 'cus-1', 'name' => 'N. A.', 'email' => null, 'phone' => '+9665*****999'],
            'items' => [],
            'installments' => [],
            'fulfillments' => [],
            'reversals' => [],
            'voids' => [],
            'statusHistory' => [],
        ];
    }

    /** @return array<string, mixed> */
    protected static function sessionData(string $orderId = 'ord-1', ?string $url = 'https://checkout.example/pay/ord-1'): array
    {
        return [
            'installmentId' => $orderId,
            'providerSessionId' => 'sess-0001',
            'paymentUrl' => $url,
            'status' => 'New',
        ];
    }

    /** @return array<string, mixed> */
    protected static function vectors(): array
    {
        $json = (string) file_get_contents(__DIR__ . '/../fixtures/webhook-signature.json');
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
