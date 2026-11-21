<?php

declare(strict_types=1);

namespace Qasimha\WooCommerce\Tests\Support;

use RuntimeException;

/**
 * Thrown by stubs that would call exit() in WordPress (wp_send_json, wp_safe_redirect helpers).
 */
final class Terminated extends RuntimeException
{
}
