<?php

declare(strict_types=1);

/**
 * Minimal in-memory stand-ins for the WordPress and WooCommerce classes the plugin touches.
 */

namespace {

    use Qasimha\WooCommerce\Tests\Support\State;

    class WP_Error
    {
        /** @param mixed $data */
        public function __construct(private string $code = '', private string $message = '', private $data = '')
        {
        }

        public function get_error_code(): string
        {
            return $this->code;
        }

        public function get_error_message(): string
        {
            return $this->message;
        }
    }

    class WC_Product
    {
        private ?string $sku = null;
        private bool $virtual = false;
        private bool $downloadable = false;
        private int $image_id = 0;
        private string $price = '0';
        private bool $purchasable = true;

        public function __construct(private int $id)
        {
        }

        public function get_id(): int
        {
            return $this->id;
        }

        public function set_sku(?string $sku): self
        {
            $this->sku = $sku;

            return $this;
        }

        public function get_sku(): string
        {
            return (string) $this->sku;
        }

        public function set_virtual(bool $virtual): self
        {
            $this->virtual = $virtual;

            return $this;
        }

        public function is_virtual(): bool
        {
            return $this->virtual;
        }

        public function set_downloadable(bool $downloadable): self
        {
            $this->downloadable = $downloadable;

            return $this;
        }

        public function is_downloadable(): bool
        {
            return $this->downloadable;
        }

        public function set_image_id(int $image_id): self
        {
            $this->image_id = $image_id;

            return $this;
        }

        public function get_image_id(): int
        {
            return $this->image_id;
        }

        public function set_price(string $price): self
        {
            $this->price = $price;

            return $this;
        }

        public function get_price(): string
        {
            return $this->price;
        }

        public function set_purchasable(bool $purchasable): self
        {
            $this->purchasable = $purchasable;

            return $this;
        }

        public function is_purchasable(): bool
        {
            return $this->purchasable;
        }
    }

    abstract class WC_Order_Item
    {
        protected string $name = '';

        public function __construct(protected int $id)
        {
        }

        public function get_id(): int
        {
            return $this->id;
        }

        public function set_name(string $name): static
        {
            $this->name = $name;

            return $this;
        }

        public function get_name(): string
        {
            return $this->name;
        }

        abstract public function get_type(): string;
    }

    class WC_Order_Item_Product extends WC_Order_Item
    {
        private int $quantity = 1;
        private string $subtotal = '0';
        private string $total = '0';
        private string $subtotal_tax = '0';
        private string $total_tax = '0';
        private int $product_id = 0;
        private int $variation_id = 0;
        private ?WC_Product $product = null;

        public function get_type(): string
        {
            return 'line_item';
        }

        public function set_quantity(int $quantity): self
        {
            $this->quantity = $quantity;

            return $this;
        }

        public function get_quantity(): int
        {
            return $this->quantity;
        }

        public function set_subtotal(string $subtotal): self
        {
            $this->subtotal = $subtotal;

            return $this;
        }

        public function get_subtotal(): string
        {
            return $this->subtotal;
        }

        public function set_total(string $total): self
        {
            $this->total = $total;

            return $this;
        }

        public function get_total(): string
        {
            return $this->total;
        }

        public function set_subtotal_tax(string $tax): self
        {
            $this->subtotal_tax = $tax;

            return $this;
        }

        public function get_subtotal_tax(): string
        {
            return $this->subtotal_tax;
        }

        public function set_total_tax(string $tax): self
        {
            $this->total_tax = $tax;

            return $this;
        }

        public function get_total_tax(): string
        {
            return $this->total_tax;
        }

        public function set_product_id(int $id): self
        {
            $this->product_id = $id;

            return $this;
        }

        public function get_product_id(): int
        {
            return $this->product_id;
        }

        public function set_variation_id(int $id): self
        {
            $this->variation_id = $id;

            return $this;
        }

        public function get_variation_id(): int
        {
            return $this->variation_id;
        }

        public function set_product(?WC_Product $product): self
        {
            $this->product = $product;
            if ($product !== null && $this->product_id === 0) {
                $this->product_id = $product->get_id();
            }

            return $this;
        }

        public function get_product(): ?WC_Product
        {
            return $this->product;
        }
    }

    class WC_Order_Item_Fee extends WC_Order_Item
    {
        private string $total = '0';
        private string $total_tax = '0';

        public function get_type(): string
        {
            return 'fee';
        }

        public function set_total(string $total): self
        {
            $this->total = $total;

            return $this;
        }

        public function get_total(): string
        {
            return $this->total;
        }

        public function set_total_tax(string $tax): self
        {
            $this->total_tax = $tax;

            return $this;
        }

        public function get_total_tax(): string
        {
            return $this->total_tax;
        }
    }

    /**
     * @method string get_billing_first_name()
     * @method string get_billing_last_name()
     * @method string get_billing_address_1()
     * @method string get_billing_address_2()
     * @method string get_billing_city()
     * @method string get_billing_state()
     * @method string get_billing_postcode()
     * @method string get_billing_country()
     * @method string get_billing_phone()
     * @method string get_billing_email()
     * @method string get_shipping_first_name()
     * @method string get_shipping_last_name()
     * @method string get_shipping_address_1()
     * @method string get_shipping_address_2()
     * @method string get_shipping_city()
     * @method string get_shipping_state()
     * @method string get_shipping_postcode()
     * @method string get_shipping_country()
     * @method string get_shipping_phone()
     */
    class WC_Order
    {
        private string $status = 'pending';

        /** @var array<string, mixed> */
        private array $meta = [];

        /** @var list<WC_Order_Item> */
        private array $items = [];

        /** @var list<string> */
        public array $notes = [];

        /** @var list<array{0: string, 1: string, 2: string}> */
        public array $status_changes = [];

        public int $saves = 0;

        private string $total = '0';
        private string $shipping_total = '0';
        private string $total_tax = '0';
        private string $currency = 'SAR';
        private string $payment_method = 'qasimha';
        private int $customer_id = 0;
        private string $transaction_id = '';
        private ?int $date_paid = null;

        /** @var array<string, string> */
        private array $billing = [];

        /** @var array<string, string> */
        private array $shipping = [];

        public function __construct(private int $id, private ?string $number = null)
        {
            State::$orders[$id] = $this;
        }

        public function get_id(): int
        {
            return $this->id;
        }

        public function get_order_number(): string
        {
            return $this->number ?? (string) $this->id;
        }

        public function get_status(): string
        {
            return $this->status;
        }

        /** @param string|list<string> $status */
        public function has_status($status): bool
        {
            return in_array($this->status, (array) $status, true);
        }

        public function set_status(string $status): self
        {
            $this->status = $status;

            return $this;
        }

        public function update_status(string $status, string $note = ''): bool
        {
            $this->status_changes[] = [$this->status, $status, $note];
            $this->status = $status;
            if ($note !== '') {
                $this->notes[] = $note;
            }
            $this->saves++;

            return true;
        }

        public function get_meta(string $key, bool $single = true): mixed
        {
            return $this->meta[$key] ?? '';
        }

        public function update_meta_data(string $key, mixed $value): void
        {
            $this->meta[$key] = $value;
        }

        public function delete_meta_data(string $key): void
        {
            unset($this->meta[$key]);
        }

        public function save(): int
        {
            $this->saves++;
            State::$orders[$this->id] = $this;

            return $this->id;
        }

        public function add_order_note(string $note, int $is_customer_note = 0): int
        {
            $this->notes[] = $note;

            return count($this->notes);
        }

        public function add_item(WC_Order_Item $item): self
        {
            $this->items[] = $item;

            return $this;
        }

        /** @return list<WC_Order_Item> */
        public function get_items(string $type = 'line_item'): array
        {
            return array_values(array_filter($this->items, static fn (WC_Order_Item $item): bool => $item->get_type() === $type));
        }

        public function set_total(string $total): self
        {
            $this->total = $total;

            return $this;
        }

        public function get_total(): string
        {
            return $this->total;
        }

        public function set_shipping_total(string $total): self
        {
            $this->shipping_total = $total;

            return $this;
        }

        public function get_shipping_total(): string
        {
            return $this->shipping_total;
        }

        public function set_total_tax(string $tax): self
        {
            $this->total_tax = $tax;

            return $this;
        }

        public function get_total_tax(): string
        {
            return $this->total_tax;
        }

        public function set_currency(string $currency): self
        {
            $this->currency = $currency;

            return $this;
        }

        public function get_currency(): string
        {
            return $this->currency;
        }

        public function set_payment_method(string $method): self
        {
            $this->payment_method = $method;

            return $this;
        }

        public function get_payment_method(): string
        {
            return $this->payment_method;
        }

        public function set_customer_id(int $id): self
        {
            $this->customer_id = $id;

            return $this;
        }

        public function get_customer_id(): int
        {
            return $this->customer_id;
        }

        /** @param array<string, string> $fields */
        public function set_billing(array $fields): self
        {
            $this->billing = $fields;

            return $this;
        }

        /** @param array<string, string> $fields */
        public function set_shipping(array $fields): self
        {
            $this->shipping = $fields;

            return $this;
        }

        /** @param list<mixed> $arguments */
        public function __call(string $name, array $arguments): mixed
        {
            if (preg_match('/^get_(billing|shipping)_(.+)$/', $name, $match) === 1) {
                $bag = $match[1] === 'billing' ? $this->billing : $this->shipping;

                return $bag[$match[2]] ?? '';
            }
            throw new BadMethodCallException($name);
        }

        public function has_shipping_address(): bool
        {
            return ($this->shipping['address_1'] ?? '') !== '' || ($this->shipping['city'] ?? '') !== '';
        }

        public function payment_complete(string $transaction_id = ''): bool
        {
            if ($this->has_status(['pending', 'failed', 'on-hold', 'cancelled'])) {
                if ($transaction_id !== '') {
                    $this->transaction_id = $transaction_id;
                }
                $this->date_paid ??= time();
                $this->status_changes[] = [$this->status, 'processing', 'payment_complete'];
                $this->status = 'processing';
                $this->saves++;
            }

            return true;
        }

        public function is_paid(): bool
        {
            return in_array($this->status, ['processing', 'completed'], true);
        }

        public function needs_payment(): bool
        {
            return in_array($this->status, ['pending', 'failed'], true);
        }

        public function get_transaction_id(): string
        {
            return $this->transaction_id;
        }

        public function get_date_paid(): ?int
        {
            return $this->date_paid;
        }

        public function get_checkout_order_received_url(): string
        {
            return 'https://shop.example/checkout/order-received/' . $this->id . '/?key=wc_order_' . $this->id;
        }

        public function get_checkout_payment_url(): string
        {
            return 'https://shop.example/checkout/order-pay/' . $this->id . '/?pay_for_order=true&key=wc_order_' . $this->id;
        }
    }

    class WC_Cart
    {
        public function __construct(private string $total)
        {
        }

        public function get_total(string $context = 'view'): string
        {
            return $this->total;
        }
    }

    class WC_Payment_Gateways
    {
        /** @return array<string, mixed> */
        public function payment_gateways(): array
        {
            return State::$payment_gateways;
        }
    }

    class WooCommerce
    {
        public ?WC_Cart $cart = null;

        public function api_request_url(string $endpoint): string
        {
            return 'https://shop.example/wc-api/' . $endpoint;
        }

        public function payment_gateways(): WC_Payment_Gateways
        {
            return new WC_Payment_Gateways();
        }
    }

    function WC(): WooCommerce
    {
        static $instance = null;
        $instance ??= new WooCommerce();
        $instance->cart = State::$cart;

        return $instance;
    }

    class WC_Settings_API
    {
        public string $id = '';
        public string $plugin_id = 'woocommerce_';

        /** @var array<string, array<string, mixed>> */
        public array $form_fields = [];

        /** @var array<string, mixed> */
        public array $settings = [];

        public function get_option_key(): string
        {
            return $this->plugin_id . $this->id . '_settings';
        }

        public function init_settings(): void
        {
            $saved = get_option($this->get_option_key(), null);
            $this->settings = is_array($saved) ? $saved : [];
            foreach ($this->form_fields as $key => $field) {
                if (!array_key_exists($key, $this->settings)) {
                    $this->settings[$key] = $field['default'] ?? '';
                }
            }
        }

        public function get_option(string $key, mixed $empty_value = null): mixed
        {
            if ($this->settings === []) {
                $this->init_settings();
            }
            $value = $this->settings[$key] ?? ($this->form_fields[$key]['default'] ?? '');

            return ($value === '' || $value === null) && $empty_value !== null ? $empty_value : $value;
        }

        public function get_field_key(string $key): string
        {
            return $this->plugin_id . $this->id . '_' . $key;
        }

        /** @param array<string, mixed> $data */
        public function get_tooltip_html(array $data): string
        {
            return '';
        }

        /** @param array<string, mixed> $data */
        public function get_description_html(array $data): string
        {
            return isset($data['description']) ? '<p class="description">' . $data['description'] . '</p>' : '';
        }

        /** @return array<string, array<string, mixed>> */
        public function get_form_fields(): array
        {
            return $this->form_fields;
        }

        public function process_admin_options(): bool
        {
            return update_option($this->get_option_key(), $this->settings);
        }
    }

    class WC_Payment_Gateway extends WC_Settings_API
    {
        public string $enabled = 'no';
        public string $title = '';
        public string $description = '';
        public string $method_title = '';
        public string $method_description = '';
        public bool $has_fields = false;
        public string $icon = '';

        /** @var list<string> */
        public array $supports = ['products'];

        public function get_description(): string
        {
            return $this->description;
        }

        public function is_available(): bool
        {
            return $this->enabled === 'yes';
        }
    }

    class WC_Admin_Settings
    {
        public static function add_error(string $text): void
        {
            State::$admin_errors[] = $text;
        }
    }

    class WC_Logger
    {
        /** @param array<string, mixed> $context */
        public function log(string $level, string $message, array $context = []): void
        {
            State::$logs[] = [$level, $message, $context];
        }
    }
}

namespace Automattic\WooCommerce\Blocks\Payments\Integrations {

    abstract class AbstractPaymentMethodType
    {
        /** @var string */
        protected $name = '';

        /** @var array<string, mixed> */
        protected $settings = [];

        abstract public function initialize();

        abstract public function is_active();

        abstract public function get_payment_method_script_handles();

        /** @return array<string, mixed> */
        public function get_payment_method_data()
        {
            return [];
        }

        public function get_name(): string
        {
            return $this->name;
        }
    }
}

namespace Automattic\WooCommerce\Blocks\Payments {

    use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

    class PaymentMethodRegistry
    {
        /** @var list<AbstractPaymentMethodType> */
        public array $registered = [];

        public function register(AbstractPaymentMethodType $type): void
        {
            $this->registered[] = $type;
        }
    }
}
