<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Unit;

use Qasimha\WooCommerce\SecretStore;
use Qasimha\WooCommerce\Settings;
use Qasimha\WooCommerce\Tests\Support\PluginTestCase;
use Qasimha\WooCommerce\Tests\Support\State;

final class SettingsTest extends PluginTestCase
{
    public function testDefaultsWhenNothingIsSaved(): void
    {
        $settings = new Settings([], $this->secrets);

        self::assertFalse($settings->is_enabled());
        self::assertSame(Settings::ENV_SANDBOX, $settings->environment());
        self::assertTrue($settings->is_sandbox());
        self::assertNull($settings->secret_key());
        self::assertFalse($settings->is_configured());
        self::assertNull($settings->publishable_key());
        self::assertNull($settings->webhook_secret());
        self::assertNull($settings->min_amount());
        self::assertNull($settings->max_amount());
        self::assertTrue($settings->show_widget_on_product());
        self::assertTrue($settings->show_widget_on_cart());
        self::assertFalse($settings->debug());
        self::assertSame(Settings::default_title(), $settings->title());
        self::assertSame(Settings::default_description(), $settings->description());
    }

    public function testSecretsAreDecryptedPerEnvironment(): void
    {
        $settings = $this->settings(['production_secret_key' => $this->secrets->encrypt('sk_live_Live123')]);

        self::assertSame(self::API_KEY, $settings->secret_key());
        self::assertSame(self::API_KEY, $settings->secret_key(Settings::ENV_SANDBOX));
        self::assertSame('sk_live_Live123', $settings->secret_key(Settings::ENV_PRODUCTION));
        self::assertSame(self::WEBHOOK_SECRET, $settings->webhook_secret());
        self::assertSame(self::PUBLISHABLE_KEY, $settings->publishable_key());
        self::assertTrue($settings->is_configured());
    }

    public function testLoadReadsTheGatewayOption(): void
    {
        State::$options[Settings::OPTION] = $this->options(['environment' => 'production', 'production_secret_key' => $this->secrets->encrypt('sk_live_X1')]);

        $settings = Settings::load();

        self::assertSame(Settings::ENV_PRODUCTION, $settings->environment());
        self::assertSame('sk_live_X1', $settings->secret_key());
    }

    public function testAnUnreadableSecretIsDetected(): void
    {
        $other = SecretStore::from_material('another-site', true);
        $settings = $this->settings(['sandbox_secret_key' => $other->encrypt(self::API_KEY)]);

        self::assertNull($settings->secret_key());
        self::assertTrue($settings->is_unreadable('sandbox_secret_key'));
        self::assertFalse($settings->is_unreadable('webhook_secret'));
        self::assertFalse($settings->is_configured());
    }

    public function testTitleAndDescriptionFollowTheLocaleWithFallbacks(): void
    {
        $settings = $this->settings(['title_ar' => 'قسّمها', 'description_en' => 'Pay later.']);

        State::$locale = 'ar';
        self::assertSame('ar', Settings::language());
        self::assertSame('قسّمها', $settings->title());
        self::assertSame(Settings::default_description(), $settings->description());

        State::$locale = 'en_GB';
        self::assertSame('en', Settings::language());
        self::assertSame(Settings::default_title(), $settings->title());
        self::assertSame('Pay later.', $settings->description());
        self::assertSame('قسّمها', $settings->title('ar'));
    }

    public function testAmountRange(): void
    {
        $settings = $this->settings(['min_amount' => '100', 'max_amount' => '5000.00']);

        self::assertSame(100.0, $settings->min_amount());
        self::assertSame(5000.0, $settings->max_amount());
        self::assertFalse($settings->amount_in_range(99.99));
        self::assertTrue($settings->amount_in_range(100.0));
        self::assertTrue($settings->amount_in_range(5000.0));
        self::assertFalse($settings->amount_in_range(5000.01));
        self::assertTrue($this->settings(['min_amount' => 'abc', 'max_amount' => '0'])->amount_in_range(1.0));
    }

    public function testAnInvalidPublishableKeyIsIgnored(): void
    {
        self::assertNull($this->settings(['publishable_key' => 'abc'])->publishable_key());
        self::assertNull($this->settings(['publishable_key' => 'sk_test_notpublic'])->publishable_key());
    }
}
