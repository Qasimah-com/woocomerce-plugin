<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Unit;

use Qasimha\WooCommerce\Gateway;
use Qasimha\WooCommerce\SecretStore;
use Qasimha\WooCommerce\Settings;
use Qasimha\WooCommerce\Tests\Support\PluginTestCase;
use Qasimha\WooCommerce\Tests\Support\State;
use WC_Cart;
use WP_Error;

final class GatewayTest extends PluginTestCase
{
    /** @param array<string, mixed> $overrides */
    private function gateway(array $overrides = []): Gateway
    {
        State::$options[Settings::OPTION] = $this->options($overrides);

        return new Gateway();
    }

    public function testDescribesItselfAndSupportsRefunds(): void
    {
        $gateway = $this->gateway();

        self::assertSame('qasimha', $gateway->id);
        self::assertSame('yes', $gateway->enabled);
        self::assertSame(['products', 'refunds'], $gateway->supports);
        self::assertSame(Settings::default_title(), $gateway->title);
        self::assertArrayHasKey('sandbox_secret_key', $gateway->form_fields);
        self::assertSame(Gateway::SECRET_FIELD, $gateway->form_fields['webhook_secret']['type']);
        self::assertStringContainsString('wc-api/qasimha_webhook', $gateway->form_fields['webhook_secret']['description']);
    }

    public function testAvailableOnlyWhenEnabledConfiguredAndInRiyals(): void
    {
        self::assertTrue($this->gateway()->is_available());
        self::assertFalse($this->gateway(['enabled' => 'no'])->is_available());
        self::assertFalse($this->gateway(['sandbox_secret_key' => ''])->is_available());

        State::$currency = 'USD';
        self::assertFalse($this->gateway()->is_available());
    }

    public function testTheAmountRangeAppliesToTheCartAndTheOrderPayPage(): void
    {
        $gateway = $this->gateway(['min_amount' => '100', 'max_amount' => '2000']);

        State::$cart = new WC_Cart('50.00');
        self::assertFalse($gateway->is_available());
        State::$cart = new WC_Cart('150.00');
        self::assertTrue($gateway->is_available());
        State::$cart = new WC_Cart('2500.00');
        self::assertFalse($gateway->is_available());

        State::$cart = null;
        $this->order(1001);
        State::$query_vars['order-pay'] = 1001;
        self::assertTrue($gateway->is_available());
        self::assertFalse($this->gateway(['max_amount' => '1000'])->is_available());
    }

    public function testABlankSecretKeepsTheStoredValue(): void
    {
        $gateway = $this->gateway();
        $stored = (string) $gateway->get_option('sandbox_secret_key');

        self::assertSame($stored, $gateway->validate_qasimha_secret_field('sandbox_secret_key', ''));
        self::assertSame($stored, $gateway->validate_qasimha_secret_field('sandbox_secret_key', '   '));
        self::assertSame([], State::$admin_errors);
    }

    public function testAnInvalidSecretIsRefusedAndTheStoredOneKept(): void
    {
        $gateway = $this->gateway();
        $stored = (string) $gateway->get_option('sandbox_secret_key');

        self::assertSame($stored, $gateway->validate_qasimha_secret_field('sandbox_secret_key', 'sk_live_WrongEnv'));
        self::assertSame($stored, $gateway->validate_qasimha_secret_field('sandbox_secret_key', 'sk_test_has space'));
        self::assertSame('', $gateway->validate_qasimha_secret_field('production_secret_key', 'sk_test_NotLive'));
        self::assertSame('', $gateway->validate_qasimha_secret_field('production_secret_key', 'sk_live_bad-chars'));
        self::assertCount(4, State::$admin_errors);
    }

    public function testAValidSecretIsStoredEncrypted(): void
    {
        $gateway = $this->gateway();

        $stored = $gateway->validate_qasimha_secret_field('sandbox_secret_key', ' sk_test_NEW123 ');
        $webhook = $gateway->validate_qasimha_secret_field('webhook_secret', 'whsec_rotated');

        self::assertTrue(SecretStore::is_encrypted($stored));
        self::assertSame('sk_test_NEW123', SecretStore::from_wordpress()->decrypt($stored));
        self::assertSame('whsec_rotated', SecretStore::from_wordpress()->decrypt($webhook));
        self::assertStringNotContainsString('NEW123', $stored);
    }

    public function testPublishableKeyValidation(): void
    {
        $gateway = $this->gateway();

        self::assertSame('pk_test_ok1', $gateway->validate_publishable_key_field('publishable_key', ' pk_test_ok1 '));
        self::assertSame('', $gateway->validate_publishable_key_field('publishable_key', ''));
        self::assertSame(self::PUBLISHABLE_KEY, $gateway->validate_publishable_key_field('publishable_key', 'bad'));
        self::assertCount(1, State::$admin_errors);
    }

    public function testAmountValidation(): void
    {
        $gateway = $this->gateway(['max_amount' => '900.00']);

        self::assertSame('100.50', $gateway->validate_min_amount_field('min_amount', '100,5'));
        self::assertSame('', $gateway->validate_min_amount_field('min_amount', ''));
        self::assertSame('900.00', $gateway->validate_max_amount_field('max_amount', 'lots'));
        self::assertCount(1, State::$admin_errors);
    }

    public function testTheSecretFieldRendersAMaskedPlaceholderAndNoValue(): void
    {
        $gateway = $this->gateway();

        $html = $gateway->generate_qasimha_secret_html('sandbox_secret_key', $gateway->form_fields['sandbox_secret_key']);

        self::assertStringContainsString('sk_test_…Xyz9', $html);
        self::assertStringContainsString('value=""', $html);
        self::assertStringContainsString('type="password"', $html);
        self::assertStringNotContainsString(self::API_KEY, $html);
        self::assertStringContainsString('Not set', $gateway->generate_qasimha_secret_html('production_secret_key', $gateway->form_fields['production_secret_key']));
    }

    public function testTheTestConnectionButtonCarriesANonceAndStoresNothing(): void
    {
        $gateway = $this->gateway();

        $html = $gateway->generate_qasimha_test_connection_html('test_connection', $gateway->form_fields['test_connection']);

        self::assertStringContainsString('data-nonce="nonce-qasimha_test_connection"', $html);
        self::assertSame('', $gateway->validate_qasimha_test_connection_field('test_connection', 'anything'));
    }

    public function testSavingWarnsAboutAPublishableKeyFromTheOtherEnvironment(): void
    {
        $gateway = $this->gateway(['publishable_key' => 'pk_live_Wrong']);

        $gateway->process_admin_options();

        self::assertCount(1, State::$admin_errors);
        self::assertStringContainsString('does not match', State::$admin_errors[0]);
    }

    public function testProcessPaymentDelegatesToTheProcessor(): void
    {
        $this->http->envelope(201, 'SESSION_CREATED', self::sessionData());
        $this->order();
        $gateway = $this->gateway();

        $this->assertSame(['result' => 'failure'], $gateway->process_payment(999));
        self::assertSame([], $this->http->requests);
    }

    public function testProcessRefundRejectsUnknownOrders(): void
    {
        self::assertInstanceOf(WP_Error::class, $this->gateway()->process_refund(999, 10.0, ''));
    }

    public function testPaymentFieldsPrintTheDescriptionAndTheCardSnippet(): void
    {
        ob_start();
        $this->gateway()->payment_fields();
        $html = (string) ob_get_clean();

        self::assertStringContainsString(Settings::default_description(), $html);
        self::assertStringContainsString('<qasimha-widget type="card-snippet"></qasimha-widget>', $html);

        ob_start();
        $this->gateway(['publishable_key' => ''])->payment_fields();
        self::assertStringNotContainsString('qasimha-widget', (string) ob_get_clean());
    }
}
