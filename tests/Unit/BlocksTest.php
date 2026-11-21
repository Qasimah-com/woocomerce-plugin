<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Unit;

use Qasimha\WooCommerce\Blocks;
use Qasimha\WooCommerce\Gateway;
use Qasimha\WooCommerce\Settings;
use Qasimha\WooCommerce\Tests\Support\PluginTestCase;
use Qasimha\WooCommerce\Tests\Support\State;

final class BlocksTest extends PluginTestCase
{
    public function testPaymentMethodDataExposesHalalaLimits(): void
    {
        $blocks = new Blocks($this->settings(['min_amount' => '100', 'max_amount' => '5000.50']));
        $blocks->initialize();

        self::assertSame('qasimha', $blocks->get_name());
        self::assertSame([
            'title' => Settings::default_title(),
            'description' => Settings::default_description(),
            'supports' => ['products', 'refunds'],
            'showWidget' => true,
            'minAmount' => 10000,
            'maxAmount' => 500050,
        ], $blocks->get_payment_method_data());
        self::assertSame([Blocks::HANDLE], $blocks->get_payment_method_script_handles());
        self::assertSame(['wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities'], State::$scripts[Blocks::HANDLE]['deps']);
    }

    public function testIsActiveFollowsTheGateway(): void
    {
        $blocks = new Blocks($this->settings());

        self::assertFalse($blocks->is_active());

        State::$options[Settings::OPTION] = $this->options();
        State::$payment_gateways = [Gateway::ID => new Gateway()];
        self::assertTrue($blocks->is_active());
    }
}
