<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Unit;

use Qasimha\WooCommerce\Tests\Support\PluginTestCase;
use Qasimha\WooCommerce\Tests\Support\State;
use Qasimha\WooCommerce\Widget;
use WC_Cart;
use WC_Product;

final class WidgetTest extends PluginTestCase
{
    public function testAmountFormatting(): void
    {
        self::assertSame('1200.00', Widget::amount('1200'));
        self::assertSame('300.50', Widget::amount(300.5));
        self::assertSame('1298.35', Widget::amount('1298.35'));
        self::assertNull(Widget::amount('0'));
        self::assertNull(Widget::amount('abc'));
        self::assertNull(Widget::amount(-1));
        self::assertNull(Widget::amount(null));
    }

    public function testElementMarkup(): void
    {
        self::assertSame('<qasimha-widget type="summary" amount="1200.00"></qasimha-widget>', Widget::element('summary', '1200.00'));
        self::assertSame('<qasimha-widget type="card-snippet"></qasimha-widget>', Widget::element('card-snippet'));
    }

    public function testConfigCarriesOnlyThePublishableKeyAndLanguage(): void
    {
        State::$locale = 'ar_SA';

        self::assertSame(['publicKey' => self::PUBLISHABLE_KEY, 'lang' => 'ar', 'country' => 'SA'], (new Widget($this->settings()))->config());
    }

    public function testTheScriptIsEnqueuedWithTheConfigBeforeIt(): void
    {
        State::$is_product = true;

        (new Widget($this->settings()))->enqueue();

        self::assertTrue(State::$scripts[Widget::HANDLE]['enqueued']);
        self::assertStringEndsWith('assets/js/qasimha-widget.js', State::$scripts[Widget::HANDLE]['src']);
        self::assertSame(
            ['window.qasimhaWidgetConfig = {"publicKey":"pk_test_Widget123","lang":"en","country":"SA"};'],
            State::$inline_scripts[Widget::HANDLE]
        );
    }

    public function testNothingLoadsOffTheShopPagesOrWithoutAKey(): void
    {
        (new Widget($this->settings()))->enqueue();
        self::assertSame([], State::$scripts);

        State::$is_checkout = true;
        (new Widget($this->settings(['publishable_key' => ''])))->enqueue();
        self::assertSame([], State::$scripts);

        (new Widget($this->settings(['enabled' => 'no'])))->enqueue();
        self::assertSame([], State::$scripts);
    }

    public function testProductSummaryPrintsTheDisplayedPrice(): void
    {
        $GLOBALS['product'] = (new WC_Product(1))->set_price('1200');

        ob_start();
        (new Widget($this->settings()))->product_summary();

        self::assertSame('<qasimha-widget type="summary" amount="1200.00"></qasimha-widget>', ob_get_clean());
    }

    public function testProductSummaryStaysQuietWhenDisabledOrUnpriced(): void
    {
        $GLOBALS['product'] = (new WC_Product(1))->set_price('0');
        ob_start();
        (new Widget($this->settings()))->product_summary();
        self::assertSame('', ob_get_clean());

        $GLOBALS['product'] = (new WC_Product(1))->set_price('1200');
        ob_start();
        (new Widget($this->settings(['widget_product' => 'no'])))->product_summary();
        self::assertSame('', ob_get_clean());
    }

    public function testCartTotalsRowUsesTheCartTotal(): void
    {
        State::$cart = new WC_Cart('1298.35');

        ob_start();
        (new Widget($this->settings()))->cart_totals();
        $html = (string) ob_get_clean();

        self::assertStringContainsString('<qasimha-widget type="summary" amount="1298.35"></qasimha-widget>', $html);
        self::assertStringStartsWith('<tr class="qasimha-instalments">', $html);
    }

    public function testTheWidgetNeverPrintsCurrencyText(): void
    {
        $GLOBALS['product'] = (new WC_Product(1))->set_price('1200');
        State::$cart = new WC_Cart('1298.35');
        $widget = new Widget($this->settings());

        ob_start();
        $widget->product_summary();
        $widget->cart_totals();
        $html = (string) ob_get_clean();

        self::assertStringNotContainsString('SAR', $html);
        self::assertStringNotContainsString('ريال', $html);
    }
}
