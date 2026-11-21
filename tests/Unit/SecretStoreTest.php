<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Qasimha\WooCommerce\SecretStore;

final class SecretStoreTest extends TestCase
{
    public function testSodiumRoundTrip(): void
    {
        $store = SecretStore::from_material('site-salt', true);

        $stored = $store->encrypt('sk_test_Abc123');

        self::assertStringStartsWith('$qs1$', $stored);
        self::assertTrue(SecretStore::is_encrypted($stored));
        self::assertSame('sk_test_Abc123', $store->decrypt($stored));
        self::assertNotSame($stored, $store->encrypt('sk_test_Abc123'));
    }

    public function testOpensslRoundTrip(): void
    {
        $store = SecretStore::from_material('site-salt', false);

        $stored = $store->encrypt('whsec_test_0123456789abcdef');

        self::assertStringStartsWith('$qo1$', $stored);
        self::assertSame('whsec_test_0123456789abcdef', $store->decrypt($stored));
    }

    public function testEitherStoreReadsTheOtherFormat(): void
    {
        $sodium = SecretStore::from_material('site-salt', true);
        $openssl = SecretStore::from_material('site-salt', false);

        self::assertSame('a', $sodium->decrypt($openssl->encrypt('a')));
        self::assertSame('b', $openssl->decrypt($sodium->encrypt('b')));
    }

    public function testDifferentKeyMaterialCannotDecrypt(): void
    {
        $stored = SecretStore::from_material('salt-one', true)->encrypt('sk_test_Abc123');

        self::assertNull(SecretStore::from_material('salt-two', true)->decrypt($stored));
    }

    public function testTamperedCiphertextIsRejected(): void
    {
        $store = SecretStore::from_material('site-salt', true);
        $stored = $store->encrypt('sk_test_Abc123');
        $flipped = substr($stored, 0, -3) . ($stored[-3] === 'A' ? 'B' : 'A') . substr($stored, -2);

        self::assertNull($store->decrypt($flipped));
        self::assertNull($store->decrypt('$qs1$not-base64!'));
        self::assertNull($store->decrypt('$qo1$AAAA'));
    }

    public function testPlaintextIsNeverTreatedAsASecret(): void
    {
        $store = SecretStore::from_material('site-salt', true);

        self::assertNull($store->decrypt('sk_test_plain'));
        self::assertFalse(SecretStore::is_encrypted('sk_test_plain'));
    }

    public function testEmptySecretStaysEmpty(): void
    {
        self::assertSame('', SecretStore::from_material('site-salt', true)->encrypt(''));
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function masks(): iterable
    {
        yield 'live key' => ['sk_live_ABCDEFGHAbCd', 'sk_live_…AbCd'];
        yield 'test key' => ['sk_test_Abc123Xyz9', 'sk_test_…Xyz9'];
        yield 'publishable' => ['pk_test_1234', 'pk_test_…1234'];
        yield 'webhook secret' => ['whsec_test_0123456789abcdef', 'whsec_…cdef'];
        yield 'short tail' => ['sk_test_ab', 'sk_test_…ab'];
        yield 'plain' => ['plain-secret', '…cret'];
        yield 'empty' => ['', ''];
    }

    /** @dataProvider masks */
    public function testMask(string $secret, string $expected): void
    {
        self::assertSame($expected, SecretStore::mask($secret));
    }
}
