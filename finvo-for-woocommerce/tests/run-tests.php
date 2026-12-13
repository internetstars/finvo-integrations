<?php

declare(strict_types=1);

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'FINVO_WC_TESTING', true );
define( 'FINVO_WC_VERSION', '1.0.0' );
define( 'FINVO_WC_FILE', dirname( __DIR__ ) . '/finvo-for-woocommerce.php' );
define( 'FINVO_WC_DIR', dirname( __DIR__ ) . '/' );
define( 'FINVO_WC_URL', 'https://sklep.example.test/wp-content/plugins/finvo-for-woocommerce/' );
define( 'FINVO_WC_TEXT_DOMAIN', 'finvo-for-woocommerce' );

$GLOBALS['finvo_test_state'] = array(
	'options'       => array(),
	'transients'    => array(),
	'user_meta'     => array(),
	'orders'        => array(),
	'hooks'         => array(),
	'notices'       => array(),
	'logs'          => array(),
	'caps'          => array( 'manage_woocommerce' => true ),
	'current_user'  => 1,
	'is_admin'      => true,
	'is_checkout'   => false,
	'http_handler'  => null,
	'http_requests' => array(),
	'last_json'     => null,
	'last_die'      => null,
	'enqueued'      => array(),
	'localized'     => array(),
	'metaboxes'     => array(),
	'wc_customer'   => null,
);

class Finvo_Test_Halt_Exception extends \RuntimeException {}

class WP_Error {

	private array $errors = array();

	private array $error_data = array();

	public function __construct( string $code = '', string $message = '', $data = '' ) {
		if ( '' !== $code ) {
			$this->add( $code, $message, $data );
		}
	}

	public function add( string $code, string $message, $data = '' ): void {
		$this->errors[ $code ][] = $message;
		if ( '' !== $data ) {
			$this->error_data[ $code ] = $data;
		}
	}

	public function get_error_codes(): array {
		return array_keys( $this->errors );
	}

	public function get_error_code(): string {
		$codes = $this->get_error_codes();
		return $codes[0] ?? '';
	}

	public function get_error_message( string $code = '' ): string {
		if ( '' === $code ) {
			$code = $this->get_error_code();
		}
		return $this->errors[ $code ][0] ?? '';
	}

	public function get_error_data( string $code = '' ) {
		if ( '' === $code ) {
			$code = $this->get_error_code();
		}
		return $this->error_data[ $code ] ?? null;
	}

	public function has_errors(): bool {
		return ! empty( $this->errors );
	}
}

class WP_Post {

	public int $ID;

	public string $post_type;

	public function __construct( int $id, string $post_type = 'shop_order' ) {
		$this->ID        = $id;
		$this->post_type = $post_type;
	}
}

class WC_DateTime extends \DateTime {

	public function date_i18n( string $format = 'Y-m-d' ): string {
		return $this->format( $format );
	}
}

class WC_Product {

	private int $id;

	private string $sku;

	private string $name;

	private string $tax_status;

	private array $meta;

	public function __construct( int $id, string $sku, string $name, string $tax_status = 'taxable', array $meta = array() ) {
		$this->id         = $id;
		$this->sku        = $sku;
		$this->name       = $name;
		$this->tax_status = $tax_status;
		$this->meta       = $meta;
	}

	public function get_id(): int {
		return $this->id;
	}

	public function get_sku(): string {
		return $this->sku;
	}

	public function get_name(): string {
		return $this->name;
	}

	public function get_tax_status(): string {
		return $this->tax_status;
	}

	public function get_meta( string $key, bool $single = true ) {
		return $this->meta[ $key ] ?? '';
	}
}

class WC_Order_Item {

	protected int $id;

	protected string $name;

	protected float $total;

	protected float $total_tax;

	protected array $taxes;

	protected string $tax_class;

	protected string $tax_status;

	protected array $meta;

	public function __construct( array $args = array() ) {
		$this->id         = (int) ( $args['id'] ?? 1 );
		$this->name       = (string) ( $args['name'] ?? '' );
		$this->total      = (float) ( $args['total'] ?? 0.0 );
		$this->total_tax  = (float) ( $args['total_tax'] ?? 0.0 );
		$this->taxes      = (array) ( $args['taxes'] ?? array() );
		$this->tax_class  = (string) ( $args['tax_class'] ?? '' );
		$this->tax_status = (string) ( $args['tax_status'] ?? 'taxable' );
		$this->meta       = (array) ( $args['meta'] ?? array() );
	}

	public function get_id(): int {
		return $this->id;
	}

	public function get_name(): string {
		return $this->name;
	}

	public function get_quantity(): float {
		return 1.0;
	}

	public function get_total(): float {
		return $this->total;
	}

	public function get_total_tax(): float {
		return $this->total_tax;
	}

	public function get_taxes(): array {
		return $this->taxes;
	}

	public function get_tax_class(): string {
		return $this->tax_class;
	}

	public function get_tax_status(): string {
		return $this->tax_status;
	}

	public function get_meta( string $key, bool $single = true ) {
		return $this->meta[ $key ] ?? '';
	}
}

class WC_Order_Item_Product extends WC_Order_Item {

	private float $quantity;

	private float $subtotal;

	private float $subtotal_tax;

	private ?WC_Product $product;

	public function __construct( array $args = array() ) {
		parent::__construct( $args );
		$this->quantity     = (float) ( $args['quantity'] ?? 1.0 );
		$this->subtotal     = (float) ( $args['subtotal'] ?? $this->total );
		$this->subtotal_tax = (float) ( $args['subtotal_tax'] ?? $this->total_tax );
		$this->product      = $args['product'] ?? null;
	}

	public function get_quantity(): float {
		return $this->quantity;
	}

	public function get_subtotal(): float {
		return $this->subtotal;
	}

	public function get_subtotal_tax(): float {
		return $this->subtotal_tax;
	}

	public function get_product(): ?WC_Product {
		return $this->product;
	}
}

class WC_Order_Item_Shipping extends WC_Order_Item {}

class WC_Order_Item_Fee extends WC_Order_Item {}

class WC_Order_Item_Tax extends WC_Order_Item {

	private int $rate_id;

	private float $rate_percent;

	public function __construct( int $rate_id, float $rate_percent ) {
		parent::__construct( array( 'name' => 'VAT ' . $rate_percent . '%' ) );
		$this->rate_id      = $rate_id;
		$this->rate_percent = $rate_percent;
	}

	public function get_rate_id(): int {
		return $this->rate_id;
	}

	public function get_rate_percent(): float {
		return $this->rate_percent;
	}
}

class WC_Order {

	protected int $id;

	protected string $order_number;

	protected string $order_key;

	protected int $user_id;

	protected string $status;

	protected string $currency;

	protected float $total;

	protected float $shipping_total;

	protected float $shipping_tax;

	protected string $shipping_method;

	protected string $payment_method;

	protected string $payment_method_title;

	protected bool $paid;

	protected ?WC_DateTime $date_created;

	protected ?WC_DateTime $date_paid;

	protected string $customer_note;

	protected array $billing;

	protected array $shipping;

	protected array $items;

	protected array $meta;

	protected array $notes = array();

	public function __construct( array $args = array() ) {
		$this->id                   = (int) ( $args['id'] ?? 1001 );
		$this->order_number         = (string) ( $args['order_number'] ?? $this->id );
		$this->order_key            = (string) ( $args['order_key'] ?? 'wc_order_key_' . $this->id );
		$this->user_id              = (int) ( $args['user_id'] ?? 0 );
		$this->status               = (string) ( $args['status'] ?? 'processing' );
		$this->currency             = (string) ( $args['currency'] ?? 'PLN' );
		$this->total                = (float) ( $args['total'] ?? 0.0 );
		$this->shipping_total       = (float) ( $args['shipping_total'] ?? 0.0 );
		$this->shipping_tax         = (float) ( $args['shipping_tax'] ?? 0.0 );
		$this->shipping_method      = (string) ( $args['shipping_method'] ?? '' );
		$this->payment_method       = (string) ( $args['payment_method'] ?? 'przelewy24' );
		$this->payment_method_title = (string) ( $args['payment_method_title'] ?? 'Przelewy24' );
		$this->paid                 = (bool) ( $args['paid'] ?? true );
		$this->date_created         = $args['date_created'] ?? new WC_DateTime( '2026-11-10 12:00:00' );
		$this->date_paid            = array_key_exists( 'date_paid', $args ) ? $args['date_paid'] : new WC_DateTime( '2026-11-10 12:05:00' );
		$this->customer_note        = (string) ( $args['customer_note'] ?? '' );
		$this->billing              = (array) ( $args['billing'] ?? array() );
		$this->shipping             = (array) ( $args['shipping'] ?? array() );
		$this->items                = (array) ( $args['items'] ?? array() );
		$this->meta                 = (array) ( $args['meta'] ?? array() );
	}

	public function get_id(): int {
		return $this->id;
	}

	public function get_order_number(): string {
		return $this->order_number;
	}

	public function get_order_key(): string {
		return $this->order_key;
	}

	public function get_user_id(): int {
		return $this->user_id;
	}

	public function get_customer_id(): int {
		return $this->user_id;
	}

	public function get_status(): string {
		return $this->status;
	}

	public function get_currency(): string {
		return $this->currency;
	}

	public function get_total(): float {
		return $this->total;
	}

	public function get_shipping_total(): float {
		return $this->shipping_total;
	}

	public function get_shipping_tax(): float {
		return $this->shipping_tax;
	}

	public function get_shipping_method(): string {
		return $this->shipping_method;
	}

	public function get_payment_method(): string {
		return $this->payment_method;
	}

	public function get_payment_method_title(): string {
		return $this->payment_method_title;
	}

	public function is_paid(): bool {
		return $this->paid;
	}

	public function get_date_created(): ?WC_DateTime {
		return $this->date_created;
	}

	public function get_date_paid(): ?WC_DateTime {
		return $this->date_paid;
	}

	public function get_customer_note(): string {
		return $this->customer_note;
	}

	public function get_edit_order_url(): string {
		return 'https://sklep.example.test/wp-admin/admin.php?page=wc-orders&action=edit&id=' . $this->id;
	}

	public function get_billing_first_name(): string {
		return (string) ( $this->billing['first_name'] ?? '' );
	}

	public function get_billing_last_name(): string {
		return (string) ( $this->billing['last_name'] ?? '' );
	}

	public function get_billing_company(): string {
		return (string) ( $this->billing['company'] ?? '' );
	}

	public function get_billing_address_1(): string {
		return (string) ( $this->billing['address_1'] ?? '' );
	}

	public function get_billing_address_2(): string {
		return (string) ( $this->billing['address_2'] ?? '' );
	}

	public function get_billing_city(): string {
		return (string) ( $this->billing['city'] ?? '' );
	}

	public function get_billing_postcode(): string {
		return (string) ( $this->billing['postcode'] ?? '' );
	}

	public function get_billing_country(): string {
		return (string) ( $this->billing['country'] ?? 'PL' );
	}

	public function get_billing_email(): string {
		return (string) ( $this->billing['email'] ?? '' );
	}

	public function get_billing_phone(): string {
		return (string) ( $this->billing['phone'] ?? '' );
	}

	public function get_shipping_first_name(): string {
		return (string) ( $this->shipping['first_name'] ?? '' );
	}

	public function get_shipping_last_name(): string {
		return (string) ( $this->shipping['last_name'] ?? '' );
	}

	public function get_shipping_company(): string {
		return (string) ( $this->shipping['company'] ?? '' );
	}

	public function get_shipping_address_1(): string {
		return (string) ( $this->shipping['address_1'] ?? '' );
	}

	public function get_shipping_address_2(): string {
		return (string) ( $this->shipping['address_2'] ?? '' );
	}

	public function get_shipping_city(): string {
		return (string) ( $this->shipping['city'] ?? '' );
	}

	public function get_shipping_postcode(): string {
		return (string) ( $this->shipping['postcode'] ?? '' );
	}

	public function get_shipping_country(): string {
		return (string) ( $this->shipping['country'] ?? '' );
	}

	public function get_items( $types = 'line_item' ): array {
		$type_list = is_array( $types ) ? $types : array( $types );
		$collected = array();
		foreach ( $type_list as $type ) {
			if ( isset( $this->items[ $type ] ) && is_array( $this->items[ $type ] ) ) {
				foreach ( $this->items[ $type ] as $key => $item ) {
					$collected[ $key ] = $item;
				}
			}
		}
		return $collected;
	}

	public function get_meta( string $key, bool $single = true ) {
		return $this->meta[ $key ] ?? '';
	}

	public function update_meta_data( string $key, $value ): void {
		$this->meta[ $key ] = $value;
	}

	public function delete_meta_data( string $key ): void {
		unset( $this->meta[ $key ] );
	}

	public function save(): int {
		$GLOBALS['finvo_test_state']['orders'][ $this->id ] = $this;
		return $this->id;
	}

	public function add_order_note( string $note ): int {
		$this->notes[] = $note;
		return count( $this->notes );
	}

	public function get_order_notes(): array {
		return $this->notes;
	}
}

class WC_Order_Refund extends WC_Order {

	private int $parent_id;

	private float $amount;

	private string $reason;

	public function __construct( array $args = array() ) {
		parent::__construct( $args );
		$this->parent_id = (int) ( $args['parent_id'] ?? 1001 );
		$this->amount    = (float) ( $args['amount'] ?? 0.0 );
		$this->reason    = (string) ( $args['reason'] ?? '' );
	}

	public function get_parent_id(): int {
		return $this->parent_id;
	}

	public function get_amount(): float {
		return $this->amount;
	}

	public function get_reason(): string {
		return $this->reason;
	}
}

class Finvo_Test_Logger {

	public function log( string $level, string $message, array $context = array() ): void {
		$GLOBALS['finvo_test_state']['logs'][] = array(
			'level'   => $level,
			'message' => $message,
			'context' => $context,
		);
	}
}

function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

function add_action( string $tag, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	$GLOBALS['finvo_test_state']['hooks'][ $tag ][] = array( $callback, $priority, $accepted_args );
	return true;
}

function add_filter( string $tag, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	return add_action( $tag, $callback, $priority, $accepted_args );
}

function get_option( string $key, $default = false ) {
	if ( array_key_exists( $key, $GLOBALS['finvo_test_state']['options'] ) ) {
		return $GLOBALS['finvo_test_state']['options'][ $key ];
	}
	return $default;
}

function update_option( string $key, $value, $autoload = null ): bool {
	$GLOBALS['finvo_test_state']['options'][ $key ] = $value;
	return true;
}

function delete_option( string $key ): bool {
	unset( $GLOBALS['finvo_test_state']['options'][ $key ] );
	return true;
}

function get_transient( string $key ) {
	return $GLOBALS['finvo_test_state']['transients'][ $key ] ?? false;
}

function set_transient( string $key, $value, int $expiration = 0 ): bool {
	$GLOBALS['finvo_test_state']['transients'][ $key ] = $value;
	return true;
}

function delete_transient( string $key ): bool {
	unset( $GLOBALS['finvo_test_state']['transients'][ $key ] );
	return true;
}

function get_user_meta( int $user_id, string $key, bool $single = false ) {
	return $GLOBALS['finvo_test_state']['user_meta'][ $user_id ][ $key ] ?? '';
}

function update_user_meta( int $user_id, string $key, $value ): bool {
	$GLOBALS['finvo_test_state']['user_meta'][ $user_id ][ $key ] = $value;
	return true;
}

function wp_parse_args( $args, array $defaults = array() ): array {
	if ( is_array( $args ) ) {
		return array_merge( $defaults, $args );
	}
	return $defaults;
}

function wp_unslash( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'wp_unslash', $value );
	}
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

function sanitize_text_field( string $str ): string {
	$stripped = strip_tags( $str );
	$cleaned  = preg_replace( '/[\r\n\t]+/', ' ', $stripped );
	return trim( is_string( $cleaned ) ? $cleaned : '' );
}

function sanitize_key( string $key ): string {
	$lower = strtolower( $key );
	$clean = preg_replace( '/[^a-z0-9_\-]/', '', $lower );
	return is_string( $clean ) ? $clean : '';
}

function sanitize_file_name( string $filename ): string {
	$clean = preg_replace( '/[^a-zA-Z0-9._\-]/', '-', $filename );
	return trim( is_string( $clean ) ? $clean : '', '.-' );
}

function esc_url_raw( string $url, ?array $protocols = null ): string {
	$trimmed = trim( $url );
	if ( '' === $trimmed ) {
		return '';
	}
	$allowed = $protocols ?? array( 'http', 'https' );
	$scheme  = strtolower( (string) parse_url( $trimmed, PHP_URL_SCHEME ) );
	if ( '' === $scheme || ! in_array( $scheme, $allowed, true ) ) {
		return '';
	}
	return filter_var( $trimmed, FILTER_SANITIZE_URL ) ?: '';
}

function esc_url( string $url ): string {
	return htmlspecialchars( esc_url_raw( $url ), ENT_QUOTES, 'UTF-8' );
}

function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

function esc_attr( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
}

function wp_kses_post( string $data ): string {
	return $data;
}

function wp_parse_url( string $url, int $component = -1 ) {
	return parse_url( $url, $component );
}

function wp_json_encode( $data ) {
	return json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
}

function absint( $maybeint ): int {
	return abs( (int) $maybeint );
}

function is_email( string $email ): bool {
	return false !== filter_var( $email, FILTER_VALIDATE_EMAIL );
}

function __( string $text, string $domain = 'default' ): string {
	return $text;
}

function esc_html__( string $text, string $domain = 'default' ): string {
	return esc_html( $text );
}

function esc_html_e( string $text, string $domain = 'default' ): void {
	echo esc_html( $text );
}

function esc_attr__( string $text, string $domain = 'default' ): string {
	return esc_attr( $text );
}

function checked( $checked, $current = true, bool $display = true ): string {
	$result = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';
	if ( $display ) {
		echo $result;
	}
	return $result;
}

function selected( $selected, $current = true, bool $display = true ): string {
	$result = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
	if ( $display ) {
		echo $result;
	}
	return $result;
}

function wp_create_nonce( string $action = '-1' ): string {
	return hash( 'sha256', 'finvo_test_nonce|' . $action );
}

function wp_verify_nonce( string $nonce, string $action = '-1' ) {
	return hash_equals( wp_create_nonce( $action ), $nonce ) ? 1 : false;
}

function wp_nonce_field( string $action = '-1', string $name = '_wpnonce', bool $referer = true, bool $display = true ): string {
	$field = '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '" />';
	if ( $display ) {
		echo $field;
	}
	return $field;
}

function check_ajax_referer( string $action = '-1', string $query_arg = 'nonce', bool $die = true ) {
	$nonce = '';
	if ( isset( $_REQUEST[ $query_arg ] ) ) {
		$nonce = sanitize_text_field( wp_unslash( (string) $_REQUEST[ $query_arg ] ) );
	} elseif ( isset( $_POST[ $query_arg ] ) ) {
		$nonce = sanitize_text_field( wp_unslash( (string) $_POST[ $query_arg ] ) );
	}
	$valid = wp_verify_nonce( $nonce, $action );
	if ( ! $valid && $die ) {
		$GLOBALS['finvo_test_state']['last_die'] = array(
			'message' => 'Invalid nonce',
			'status'  => 403,
		);
		throw new Finvo_Test_Halt_Exception( 'Invalid nonce' );
	}
	return $valid;
}

function current_user_can( string $capability ): bool {
	return ! empty( $GLOBALS['finvo_test_state']['caps'][ $capability ] );
}

function get_current_user_id(): int {
	return (int) $GLOBALS['finvo_test_state']['current_user'];
}

function is_user_logged_in(): bool {
	return get_current_user_id() > 0;
}

function is_admin(): bool {
	return (bool) $GLOBALS['finvo_test_state']['is_admin'];
}

function is_checkout(): bool {
	return (bool) $GLOBALS['finvo_test_state']['is_checkout'];
}

function admin_url( string $path = '' ): string {
	return 'https://sklep.example.test/wp-admin/' . ltrim( $path, '/' );
}

function home_url( string $path = '' ): string {
	return 'https://sklep.example.test/' . ltrim( $path, '/' );
}

function plugin_basename( string $file ): string {
	return 'finvo-for-woocommerce/' . basename( $file );
}

function plugin_dir_path( string $file ): string {
	return rtrim( dirname( $file ), '/\\' ) . '/';
}

function plugin_dir_url( string $file ): string {
	return FINVO_WC_URL;
}

function add_query_arg( array $args, string $url ): string {
	$separator = str_contains( $url, '?' ) ? '&' : '?';
	return $url . $separator . http_build_query( $args );
}

function wp_timezone(): \DateTimeZone {
	return new \DateTimeZone( 'Europe/Warsaw' );
}

function wp_date( string $format, ?int $timestamp = null ): string {
	$dt = new \DateTimeImmutable( null !== $timestamp ? '@' . $timestamp : 'now', wp_timezone() );
	return $dt->format( $format );
}

function wp_enqueue_style( string $handle, string $src = '', array $deps = array(), $ver = false ): void {
	$GLOBALS['finvo_test_state']['enqueued']['style'][ $handle ] = $src;
}

function wp_enqueue_script( string $handle, string $src = '', array $deps = array(), $ver = false, $in_footer = false ): void {
	$GLOBALS['finvo_test_state']['enqueued']['script'][ $handle ] = $src;
}

function wp_script_is( string $handle, string $status = 'enqueued' ): bool {
	return isset( $GLOBALS['finvo_test_state']['enqueued']['script'][ $handle ] );
}

function wp_localize_script( string $handle, string $object_name, array $l10n ): bool {
	$GLOBALS['finvo_test_state']['localized'][ $object_name ] = $l10n;
	return true;
}

function add_meta_box( string $id, string $title, $callback, $screen = null, string $context = 'advanced', string $priority = 'default' ): void {
	$GLOBALS['finvo_test_state']['metaboxes'][] = array(
		'id'     => $id,
		'title'  => $title,
		'screen' => $screen,
	);
}

function get_current_screen() {
	return null;
}

function wp_send_json_success( $data = null, int $status_code = 200 ): void {
	$GLOBALS['finvo_test_state']['last_json'] = array(
		'success' => true,
		'status'  => $status_code,
		'data'    => $data,
	);
	throw new Finvo_Test_Halt_Exception( 'json_success' );
}

function wp_send_json_error( $data = null, int $status_code = 400 ): void {
	$GLOBALS['finvo_test_state']['last_json'] = array(
		'success' => false,
		'status'  => $status_code,
		'data'    => $data,
	);
	throw new Finvo_Test_Halt_Exception( 'json_error' );
}

function wp_die( string $message = '', string $title = '', array $args = array() ): void {
	$GLOBALS['finvo_test_state']['last_die'] = array(
		'message' => $message,
		'title'   => $title,
		'status'  => (int) ( $args['response'] ?? 500 ),
	);
	throw new Finvo_Test_Halt_Exception( 'wp_die:' . ( $args['response'] ?? 500 ) );
}

function wp_remote_request( string $url, array $args = array() ) {
	$GLOBALS['finvo_test_state']['http_requests'][] = array(
		'url'     => $url,
		'method'  => $args['method'] ?? 'GET',
		'headers' => $args['headers'] ?? array(),
		'body'    => $args['body'] ?? null,
	);

	$handler = $GLOBALS['finvo_test_state']['http_handler'];
	if ( is_callable( $handler ) ) {
		return $handler( $url, $args );
	}

	return new WP_Error( 'no_mock_handler', 'No mock HTTP handler registered.' );
}

function wp_remote_retrieve_response_code( $response ): int {
	return (int) ( $response['response']['code'] ?? 0 );
}

function wp_remote_retrieve_body( $response ): string {
	return (string) ( $response['body'] ?? '' );
}

function wp_remote_retrieve_header( $response, string $header ): string {
	$headers = $response['headers'] ?? array();
	foreach ( $headers as $key => $value ) {
		if ( strtolower( (string) $key ) === strtolower( $header ) ) {
			return (string) $value;
		}
	}
	return '';
}

function wc_get_order( int $order_id ) {
	return $GLOBALS['finvo_test_state']['orders'][ $order_id ] ?? false;
}

function wc_get_page_screen_id( string $for ): string {
	return 'shop-order' === $for ? 'woocommerce_page_wc-orders' : '';
}

function wc_add_notice( string $message, string $notice_type = 'success' ): void {
	$GLOBALS['finvo_test_state']['notices'][] = array(
		'message' => $message,
		'type'    => $notice_type,
	);
}

function wc_get_logger(): Finvo_Test_Logger {
	return new Finvo_Test_Logger();
}

function WC(): object {
	return (object) array(
		'customer' => $GLOBALS['finvo_test_state']['wc_customer'],
	);
}

$plugin_classes = array(
	'includes/class-finvo-wc-settings.php',
	'includes/class-finvo-wc-nip-validator.php',
	'includes/class-finvo-wc-api-client.php',
	'includes/class-finvo-wc-order-mapper.php',
	'includes/class-finvo-wc-invoice-service.php',
	'includes/class-finvo-wc-checkout.php',
	'includes/class-finvo-wc-admin-settings.php',
	'includes/class-finvo-wc-order-admin.php',
	'includes/class-finvo-wc-frontend.php',
);

foreach ( $plugin_classes as $rel_file ) {
	$full_path = FINVO_WC_DIR . $rel_file;
	if ( ! file_exists( $full_path ) ) {
		fwrite( STDERR, "Missing plugin class file: {$rel_file}\n" );
		exit( 1 );
	}
	require_once $full_path;
}

$passed = 0;
$failed = 0;

function finvo_assert( bool $condition, string $label ): void {
	global $passed, $failed;
	if ( $condition ) {
		++$passed;
		return;
	}
	++$failed;
	fwrite( STDERR, "FAIL: {$label}\n" );
}

function finvo_assert_same( $expected, $actual, string $label ): void {
	global $passed, $failed;
	if ( $expected === $actual ) {
		++$passed;
		return;
	}
	++$failed;
	fwrite(
		STDERR,
		'FAIL: ' . $label . ' | expected=' . var_export( $expected, true ) . ' actual=' . var_export( $actual, true ) . "\n"
	);
}

function finvo_reset_state(): void {
	$GLOBALS['finvo_test_state']['options']       = array();
	$GLOBALS['finvo_test_state']['transients']    = array();
	$GLOBALS['finvo_test_state']['user_meta']     = array();
	$GLOBALS['finvo_test_state']['orders']        = array();
	$GLOBALS['finvo_test_state']['notices']       = array();
	$GLOBALS['finvo_test_state']['logs']          = array();
	$GLOBALS['finvo_test_state']['caps']          = array( 'manage_woocommerce' => true );
	$GLOBALS['finvo_test_state']['current_user']  = 1;
	$GLOBALS['finvo_test_state']['http_requests'] = array();
	$GLOBALS['finvo_test_state']['http_handler']  = null;
	$GLOBALS['finvo_test_state']['last_json']     = null;
	$GLOBALS['finvo_test_state']['last_die']      = null;
	$_POST                                        = array();
	$_GET                                         = array();
	$_REQUEST                                     = array();
}

function finvo_run_halting( callable $fn ): void {
	try {
		$fn();
	} catch ( Finvo_Test_Halt_Exception $e ) {
		return;
	}
}

function finvo_make_b2b_order( int $id = 10401 ): WC_Order {
	$product = new WC_Product( 55, 'SKU-ANC-01', 'Sluchawki ANC', 'taxable', array( '_finvo_gtu_code' => 'GTU_06' ) );
	$item    = new WC_Order_Item_Product(
		array(
			'id'           => 10,
			'name'         => 'Sluchawki ANC',
			'quantity'     => 2,
			'total'        => 325.20,
			'total_tax'    => 74.80,
			'subtotal'     => 406.50,
			'subtotal_tax' => 93.50,
			'taxes'        => array( 'total' => array( 1 => 74.80 ) ),
			'product'      => $product,
		)
	);
	$shipping_item = new WC_Order_Item_Shipping(
		array(
			'id'        => 11,
			'name'      => 'Kurier InPost',
			'total'     => 16.25,
			'total_tax' => 3.74,
			'taxes'     => array( 'total' => array( 1 => 3.74 ) ),
		)
	);
	$tax_item = new WC_Order_Item_Tax( 1, 23.0 );

	$order = new WC_Order(
		array(
			'id'                   => $id,
			'order_number'         => 'WC-' . $id,
			'order_key'            => 'wc_order_secret_' . $id,
			'user_id'              => 42,
			'status'               => 'processing',
			'currency'             => 'PLN',
			'total'                => 419.99,
			'shipping_total'       => 16.25,
			'shipping_tax'         => 3.74,
			'shipping_method'      => 'Kurier InPost',
			'payment_method'       => 'stripe',
			'payment_method_title' => 'Stripe Card',
			'paid'                 => true,
			'billing'              => array(
				'first_name' => 'Jan',
				'last_name'  => 'Kowalski',
				'company'    => 'TechCorp Sp. z o.o.',
				'address_1'  => 'ul. Marszalkowska 10/5',
				'city'       => 'Warszawa',
				'postcode'   => '00-001',
				'country'    => 'PL',
				'email'      => 'jan@techcorp.pl',
				'phone'      => '+48123456789',
			),
			'items'                => array(
				'line_item' => array( 10 => $item ),
				'shipping'  => array( 11 => $shipping_item ),
				'tax'       => array( 12 => $tax_item ),
			),
			'meta'                 => array(
				'_billing_finvo_nip'          => 'PL 525-244-57-67',
				'_billing_finvo_want_invoice' => 'yes',
			),
		)
	);
	$order->save();
	return $order;
}

finvo_reset_state();
finvo_assert_same( 'PL5252445767', Finvo_WC_Nip_Validator::normalize( ' pl 525-244-57-67 ' ), 'NIP normalize strips prefix spaces and dashes' );
finvo_assert( Finvo_WC_Nip_Validator::is_valid_polish_nip( '5252445767' ), 'Valid PL NIP plain digits' );
finvo_assert( Finvo_WC_Nip_Validator::is_valid_polish_nip( 'PL 526-104-08-28' ), 'Valid PL NIP with prefix and dashes' );
finvo_assert( ! Finvo_WC_Nip_Validator::is_valid_polish_nip( '5252445768' ), 'Invalid PL NIP checksum rejected' );
finvo_assert( ! Finvo_WC_Nip_Validator::is_valid_polish_nip( '0000000000' ), 'All-zero PL NIP rejected' );
finvo_assert( Finvo_WC_Nip_Validator::is_valid_eu_vat( 'DE123456789' ), 'Valid DE VAT accepted' );
finvo_assert( Finvo_WC_Nip_Validator::is_valid_eu_vat( 'CZ12345678' ), 'Valid CZ VAT accepted' );
finvo_assert( Finvo_WC_Nip_Validator::is_valid_eu_vat( 'FRXX123456789' ), 'Valid FR VAT accepted' );
finvo_assert( ! Finvo_WC_Nip_Validator::is_valid_eu_vat( 'DE123' ), 'Short DE VAT rejected' );
finvo_assert( Finvo_WC_Nip_Validator::is_valid( '5252445767', 'PL' ), 'is_valid PL NIP' );
finvo_assert( Finvo_WC_Nip_Validator::is_valid( '123456789', 'DE' ), 'is_valid DE VAT without prefix' );
finvo_assert( ! Finvo_WC_Nip_Validator::is_valid( 'BAD-VAT', 'PL' ), 'is_valid rejects malformed value' );

finvo_reset_state();
$defaults = Finvo_WC_Settings::get_defaults();
finvo_assert_same( 'https://api.finvo.pl', $defaults['api_url'], 'Settings default api_url' );
finvo_assert( ! Finvo_WC_Settings::is_configured(), 'Settings not configured without API key' );
Finvo_WC_Settings::update(
	array_merge(
		Finvo_WC_Settings::get_defaults(),
		array(
			'api_url'               => 'https://api.finvo.pl/',
			'api_key'               => 'fnv_live_1234567890abcdef',
			'company_id'            => 'comp_123',
			'default_document_kind' => 'INVALID_KIND',
			'auto_send_ksef'        => 'yes',
			'auto_vat_on_completed' => 'no',
		)
	)
);
finvo_assert( Finvo_WC_Settings::is_configured(), 'Settings configured with URL and API key' );
finvo_assert_same( 'https://api.finvo.pl', Finvo_WC_Settings::get( 'api_url' ), 'Settings trims trailing slash on URL' );
finvo_assert_same( 'VAT', Finvo_WC_Settings::get( 'default_document_kind' ), 'Settings falls back invalid kind to VAT' );
finvo_assert_same( 'yes', Finvo_WC_Settings::get( 'auto_send_ksef' ), 'Settings stores checkbox yes' );
finvo_assert_same( 'no', Finvo_WC_Settings::get( 'auto_vat_on_completed' ), 'Settings stores checkbox no' );
$masked = Finvo_WC_Settings::mask_api_key( 'fnv_live_1234567890abcdef' );
finvo_assert( str_starts_with( $masked, 'fnv_' ) && str_ends_with( $masked, 'cdef' ) && str_contains( $masked, '*' ), 'mask_api_key masks middle characters' );
Finvo_WC_Settings::update(
	array_merge(
		Finvo_WC_Settings::get_defaults(),
		array(
			'api_url' => 'javascript:alert(1)',
			'api_key' => $masked,
		)
	)
);
finvo_assert_same( 'https://api.finvo.pl', Finvo_WC_Settings::get( 'api_url' ), 'Settings rejects javascript URL' );
finvo_assert_same( 'fnv_live_1234567890abcdef', Finvo_WC_Settings::get( 'api_key' ), 'Settings preserves API key when masked value submitted' );
Finvo_WC_Settings::save_dictionaries(
	array(
		'company'      => array( 'id' => 'comp_123', 'name' => 'Demo Sp. z o.o.' ),
		'templates'    => array( array( 'id' => 'tpl_1', 'name' => 'Modern' ) ),
		'bankAccounts' => array( array( 'id' => 'ba_1', 'name' => 'PLN' ) ),
	)
);
$saved_dicts = Finvo_WC_Settings::get_dictionaries();
finvo_assert_same( 'Demo Sp. z o.o.', $saved_dicts['company']['name'] ?? '', 'Dictionaries saved and retrieved' );

finvo_reset_state();
Finvo_WC_Settings::update(
	array_merge(
		Finvo_WC_Settings::get_defaults(),
		array(
			'api_url'    => 'https://api.finvo.pl/api/v1/',
			'api_key'    => 'fnv_test_secret_9999',
			'company_id' => 'comp_777',
		)
	)
);
$GLOBALS['finvo_test_state']['http_handler'] = function ( string $url, array $args ) {
	if ( str_ends_with( $url, '/api/v1/integrations/ping' ) ) {
		return array(
			'response' => array( 'code' => 200 ),
			'headers'  => array( 'content-type' => 'application/json' ),
			'body'     => wp_json_encode(
				array(
					'ok'           => true,
					'company'      => array(
						'id'              => 'comp_777',
						'name'            => 'Finvo Test Sp. z o.o.',
						'taxNo'           => '5261040828',
						'ksefEnabled'     => true,
						'ksefEnvironment' => 'test',
					),
					'templates'    => array( array( 'id' => 'tpl_1', 'name' => 'Modern' ) ),
					'bankAccounts' => array( array( 'id' => 'ba_1', 'name' => 'Firmowe', 'accountNumber' => 'PL61109010140000071219812874', 'currency' => 'PLN' ) ),
					'warehouses'   => array( array( 'id' => 'wh_1', 'name' => 'Glowny' ) ),
				)
			),
		);
	}
	if ( str_ends_with( $url, '/api/v1/integrations/orders/invoice' ) ) {
		$decoded = json_decode( (string) ( $args['body'] ?? '{}' ), true );
		$kind    = $decoded['kind'] ?? 'VAT';
		return array(
			'response' => array( 'code' => 201 ),
			'headers'  => array( 'content-type' => 'application/json' ),
			'body'     => wp_json_encode(
				array(
					'id'           => 'PROFORMA' === $kind ? 'prof_001' : 'inv_001',
					'number'       => 'PROFORMA' === $kind ? 'PRO/2026/11/001' : 'FV/2026/11/001',
					'kind'         => $kind,
					'publicPdfUrl' => '/api/v1/invoice/tok_abc.pdf',
				)
			),
		);
	}
	if ( str_ends_with( $url, '/api/v1/integrations/orders/refund' ) ) {
		return array(
			'response' => array( 'code' => 201 ),
			'headers'  => array( 'content-type' => 'application/json' ),
			'body'     => wp_json_encode(
				array(
					'id'     => 'kor_001',
					'number' => 'KOR/2026/11/001',
					'kind'   => 'CORRECTION',
				)
			),
		);
	}
	if ( str_contains( $url, '/ksef/send' ) ) {
		return array(
			'response' => array( 'code' => 200 ),
			'headers'  => array( 'content-type' => 'application/json' ),
			'body'     => wp_json_encode(
				array(
					'status'     => 'SENT',
					'ksefStatus' => 'SENT',
				)
			),
		);
	}
	if ( str_contains( $url, '/ksef/invoices/' ) && str_ends_with( $url, '/status' ) ) {
		return array(
			'response' => array( 'code' => 200 ),
			'headers'  => array( 'content-type' => 'application/json' ),
			'body'     => wp_json_encode(
				array(
					'status'     => 'ACCEPTED',
					'ksefStatus' => 'ACCEPTED',
					'ksefNumber' => '5261040828-20261110-ABCDEF123456-01',
				)
			),
		);
	}
	if ( str_ends_with( $url, '/send_by_email' ) ) {
		return array(
			'response' => array( 'code' => 200 ),
			'headers'  => array( 'content-type' => 'application/json' ),
			'body'     => wp_json_encode( array( 'sent' => true ) ),
		);
	}
	if ( str_ends_with( $url, '/api/v1/invoices/inv_bad.pdf' ) ) {
		return array(
			'response' => array( 'code' => 200 ),
			'headers'  => array( 'content-type' => 'text/html' ),
			'body'     => '<html>not a pdf</html>',
		);
	}
	if ( str_ends_with( $url, '.pdf' ) ) {
		return array(
			'response' => array( 'code' => 200 ),
			'headers'  => array(
				'content-type'        => 'application/pdf',
				'content-disposition' => 'attachment; filename="FV-2026-11-001.pdf"',
			),
			'body'     => "%PDF-1.4\n%FinvoTestPDF\n",
		);
	}
	return array(
		'response' => array( 'code' => 404 ),
		'headers'  => array( 'content-type' => 'application/json' ),
		'body'     => wp_json_encode( array( 'message' => 'Not found' ) ),
	);
};

$client   = new Finvo_WC_Api_Client();
$ping_res = $client->ping();
finvo_assert( ! is_wp_error( $ping_res ) && true === ( $ping_res['ok'] ?? false ), 'API client ping succeeds' );
$first_req = $GLOBALS['finvo_test_state']['http_requests'][0] ?? array();
finvo_assert_same( 'https://api.finvo.pl/api/v1/integrations/ping', $first_req['url'] ?? '', 'API client strips duplicate /api/v1/' );
finvo_assert_same( 'fnv_test_secret_9999', $first_req['headers']['X-API-Key'] ?? '', 'API client sends X-API-Key header' );
finvo_assert_same( 'comp_777', $first_req['headers']['X-Company-Id'] ?? '', 'API client sends X-Company-Id header' );

$pdf_res = $client->download_invoice_pdf( 'inv_001' );
finvo_assert( ! is_wp_error( $pdf_res ) && str_starts_with( (string) ( $pdf_res['body'] ?? '' ), '%PDF' ), 'API client downloads binary PDF' );
finvo_assert_same( 'FV-2026-11-001.pdf', $pdf_res['filename'] ?? '', 'API client parses Content-Disposition filename' );
finvo_assert_same( 'application/pdf', $pdf_res['content_type'] ?? '', 'API client returns application/pdf content_type' );

$bad_pdf = $client->download_invoice_pdf( 'inv_bad' );
finvo_assert( is_wp_error( $bad_pdf ), 'API client rejects non-PDF payload' );

$mapper    = new Finvo_WC_Order_Mapper();
$b2b_order = finvo_make_b2b_order( 10401 );
finvo_assert_same( 'PL5252445767', Finvo_WC_Order_Mapper::get_order_nip( $b2b_order ), 'Order mapper extracts normalized NIP' );
finvo_assert( Finvo_WC_Order_Mapper::order_wants_invoice( $b2b_order ), 'Order mapper detects invoice request' );

$b2b_payload = $mapper->map_order_to_invoice_payload( $b2b_order, 'VAT' );
finvo_assert_same( 'woocommerce', $b2b_payload['externalSource'] ?? '', 'Mapper externalSource is woocommerce' );
finvo_assert_same( '10401', $b2b_payload['externalId'] ?? '', 'Mapper externalId matches order ID' );
finvo_assert_same( 'VAT', $b2b_payload['kind'] ?? '', 'Mapper kind is VAT' );
finvo_assert_same( 'CARD', $b2b_payload['paymentMethod'] ?? '', 'Mapper maps Stripe gateway to CARD' );
finvo_assert_same( '5252445767', $b2b_payload['buyer']['taxNo'] ?? '', 'Mapper strips PL prefix for PL buyer NIP' );
finvo_assert_same( true, $b2b_payload['buyer']['isCompany'] ?? false, 'Mapper marks buyer as company' );
finvo_assert_same( 'SKU-ANC-01', $b2b_payload['items'][0]['sku'] ?? '', 'Mapper includes product SKU' );
finvo_assert_same( 'GTU_06', $b2b_payload['items'][0]['gtuCode'] ?? '', 'Mapper includes GTU code' );
finvo_assert_same( 23, $b2b_payload['items'][0]['tax'] ?? -1, 'Mapper snaps 23% VAT rate' );
finvo_assert_same( 100.0, (float) ( $b2b_payload['items'][0]['discountAmountGross'] ?? 0 ), 'Mapper computes discountAmountGross' );
finvo_assert_same( 'Kurier InPost', $b2b_payload['shipping']['name'] ?? '', 'Mapper includes shipping name' );
finvo_assert_same( 19.99, (float) ( $b2b_payload['shipping']['priceGross'] ?? 0 ), 'Mapper includes shipping gross' );

Finvo_WC_Settings::update(
	array_merge(
		Finvo_WC_Settings::get_defaults(),
		array(
			'api_url'               => 'https://api.finvo.pl',
			'api_key'               => 'fnv_test_secret_9999',
			'auto_detect_oss'       => 'yes',
			'b2c_without_nip_as_fp' => 'yes',
		)
	)
);
$zw_product = new WC_Product( 88, 'SKU-EDU', 'Szkolenie online', 'none' );
$eu_order   = new WC_Order(
	array(
		'id'       => 10402,
		'currency' => 'EUR',
		'total'    => 119.00,
		'billing'  => array(
			'first_name' => 'Hans',
			'last_name'  => 'Mueller',
			'country'    => 'DE',
			'email'      => 'hans@example.de',
		),
		'items'    => array(
			'line_item' => array(
				20 => new WC_Order_Item_Product(
					array(
						'id'        => 20,
						'name'      => 'Szkolenie online',
						'quantity'  => 1,
						'total'     => 100.0,
						'total_tax' => 0.0,
						'product'   => $zw_product,
					)
				),
			),
		),
	)
);
$eu_payload = $mapper->map_order_to_invoice_payload( $eu_order, 'VAT' );
finvo_assert_same( true, $eu_payload['autoDetectOss'] ?? false, 'Mapper passes autoDetectOss=true for EU B2C' );
finvo_assert_same( true, $eu_payload['options']['b2cWithoutNipAsFp'] ?? false, 'Mapper passes b2cWithoutNipAsFp=true' );
finvo_assert_same( 'ZW', $eu_payload['items'][0]['taxType'] ?? '', 'Mapper marks tax_status=none item as ZW' );
finvo_assert_same( 0, $eu_payload['items'][0]['tax'] ?? -1, 'Mapper sets tax=0 for ZW item' );

$partial_refund = new WC_Order_Refund(
	array(
		'id'        => 20501,
		'parent_id' => 10401,
		'amount'    => 200.00,
		'reason'    => 'Zwrot jednej sztuki',
		'items'     => array(
			'line_item' => array(
				30 => new WC_Order_Item_Product(
					array(
						'id'        => 30,
						'name'      => 'Sluchawki ANC',
						'quantity'  => -1,
						'total'     => -162.60,
						'total_tax' => -37.40,
						'taxes'     => array( 'total' => array( 1 => -37.40 ) ),
						'product'   => new WC_Product( 55, 'SKU-ANC-01', 'Sluchawki ANC' ),
						'meta'      => array( '_refunded_item_id' => 10 ),
					)
				),
			),
		),
	)
);
$partial_refund->save();
$partial_payload = $mapper->map_refund_to_correction_payload( $b2b_order, $partial_refund, 'inv_001' );
finvo_assert_same( 'woocommerce', $partial_payload['externalSource'] ?? '', 'Refund mapper externalSource' );
finvo_assert_same( '10401', $partial_payload['externalOrderId'] ?? '', 'Refund mapper externalOrderId' );
finvo_assert_same( '20501', $partial_payload['externalRefundId'] ?? '', 'Refund mapper externalRefundId' );
finvo_assert_same( 'inv_001', $partial_payload['originalInvoiceId'] ?? '', 'Refund mapper originalInvoiceId' );
finvo_assert_same( false, $partial_payload['isFullRefund'] ?? true, 'Partial refund sets isFullRefund=false' );
finvo_assert_same( 1.0, (float) ( $partial_payload['refundedItems'][0]['refundedQuantity'] ?? 0 ), 'Partial refund normalizes positive quantity' );

$full_refund = new WC_Order_Refund(
	array(
		'id'        => 20502,
		'parent_id' => 10401,
		'amount'    => 419.99,
		'reason'    => 'Zwrot calosciowy',
	)
);
$full_refund->save();
$full_payload = $mapper->map_refund_to_correction_payload( $b2b_order, $full_refund, 'inv_001' );
finvo_assert_same( true, $full_payload['isFullRefund'] ?? false, 'Full refund sets isFullRefund=true' );

Finvo_WC_Settings::update(
	array_merge(
		Finvo_WC_Settings::get_defaults(),
		array(
			'api_url'                 => 'https://api.finvo.pl',
			'api_key'                 => 'fnv_test_secret_9999',
			'auto_send_ksef'          => 'yes',
			'issue_only_if_requested' => 'yes',
		)
	)
);
$service = new Finvo_WC_Invoice_Service( $client, $mapper );

$no_req_order = new WC_Order(
	array(
		'id'    => 10403,
		'total' => 50.0,
	)
);
$no_req_order->save();
$skipped_res = $service->issue_invoice_for_order( $no_req_order, 'VAT', false );
finvo_assert( ! empty( $skipped_res['skipped'] ) && 'not_requested' === ( $skipped_res['reason'] ?? '' ), 'Service skips when issue_only_if_requested and customer did not request invoice' );

$prof_res = $service->issue_invoice_for_order( $b2b_order, 'PROFORMA', false );
finvo_assert( ! is_wp_error( $prof_res ), 'Service issues proforma' );
finvo_assert_same( 'prof_001', $b2b_order->get_meta( Finvo_WC_Invoice_Service::META_PROFORMA_ID, true ), 'Service persists proforma ID meta' );

$req_count_before = count( $GLOBALS['finvo_test_state']['http_requests'] );
$vat_res          = $service->issue_invoice_for_order( $b2b_order, 'VAT', false );
finvo_assert( ! is_wp_error( $vat_res ), 'Service issues VAT invoice' );
finvo_assert_same( 'inv_001', $b2b_order->get_meta( Finvo_WC_Invoice_Service::META_INVOICE_ID, true ), 'Service persists VAT invoice ID meta' );
finvo_assert_same( 'FV/2026/11/001', $b2b_order->get_meta( Finvo_WC_Invoice_Service::META_INVOICE_NUMBER, true ), 'Service persists VAT invoice number meta' );
finvo_assert_same( 'SENT', $b2b_order->get_meta( Finvo_WC_Invoice_Service::META_KSEF_STATUS, true ), 'Service auto-sends to KSeF when enabled' );

$req_count_after_first = count( $GLOBALS['finvo_test_state']['http_requests'] );
$dup_res               = $service->issue_invoice_for_order( $b2b_order, 'VAT', false );
finvo_assert( ! empty( $dup_res['idempotentReplay'] ), 'Second non-forced VAT call replays idempotently' );
finvo_assert_same( $req_count_after_first, count( $GLOBALS['finvo_test_state']['http_requests'] ), 'Second non-forced VAT call sends zero extra HTTP requests' );

$corr_res = method_exists( $service, 'issue_refund_correction' )
	? $service->issue_refund_correction( $b2b_order, $partial_refund )
	: $service->issue_correction_for_refund( $b2b_order, $partial_refund );
finvo_assert( ! is_wp_error( $corr_res ), 'Service issues refund correction' );
$summary = $service->get_order_documents_summary( $b2b_order );
finvo_assert( isset( $summary['corrections']['20501'] ), 'Service saves correction in order summary' );
finvo_assert_same( 'kor_001', $summary['corrections']['20501']['id'] ?? '', 'Correction ID persisted' );

$ksef_sync = method_exists( $service, 'refresh_order_ksef_status' )
	? $service->refresh_order_ksef_status( $b2b_order )
	: $service->sync_order_ksef_status( $b2b_order );
finvo_assert( ! is_wp_error( $ksef_sync ), 'Service refreshes KSeF status' );
finvo_assert_same( 'ACCEPTED', $b2b_order->get_meta( Finvo_WC_Invoice_Service::META_KSEF_STATUS, true ), 'KSeF status updated to ACCEPTED' );
finvo_assert_same( '5261040828-20261110-ABCDEF123456-01', $b2b_order->get_meta( Finvo_WC_Invoice_Service::META_KSEF_NUMBER, true ), 'KSeF number stored in HPOS meta' );

$email_res = $service->send_order_invoice_email( $b2b_order );
finvo_assert( ! is_wp_error( $email_res ), 'Service sends invoice email' );

$checkout = new Finvo_WC_Checkout();
$GLOBALS['finvo_test_state']['notices'] = array();
$_POST['billing_finvo_nip']             = '5252445768';
$_POST['billing_country']               = 'PL';
$checkout->validate_classic_checkout_fields();
finvo_assert_same( 1, count( $GLOBALS['finvo_test_state']['notices'] ), 'Checkout rejects invalid Polish NIP with error notice' );

$GLOBALS['finvo_test_state']['notices'] = array();
$_POST['billing_finvo_nip']             = 'PL 525-244-57-67';
$_POST['billing_country']               = 'PL';
$checkout->validate_classic_checkout_fields();
finvo_assert_same( 0, count( $GLOBALS['finvo_test_state']['notices'] ), 'Checkout accepts valid Polish NIP without error notice' );

$checkout_order = new WC_Order( array( 'id' => 10410, 'user_id' => 55 ) );
$checkout->save_classic_checkout_fields(
	$checkout_order,
	array(
		'billing_finvo_nip'          => 'pl 525-244-57-67',
		'billing_finvo_want_invoice' => '1',
	)
);
finvo_assert_same( 'PL5252445767', $checkout_order->get_meta( Finvo_WC_Checkout::META_BILLING_NIP, true ), 'Checkout saves normalized NIP to HPOS meta' );
finvo_assert_same( 'yes', $checkout_order->get_meta( Finvo_WC_Checkout::META_WANT_INVOICE, true ), 'Checkout saves want_invoice to HPOS meta' );

$admin_settings = new Finvo_WC_Admin_Settings();
$order_admin    = new Finvo_WC_Order_Admin( $service );

$GLOBALS['finvo_test_state']['caps']['manage_woocommerce'] = false;
$_POST                                                     = array(
	'nonce'    => wp_create_nonce( 'finvo_wc_admin' ),
	'order_id' => '10401',
);
$_REQUEST                                                  = $_POST;
$GLOBALS['finvo_test_state']['last_json']                  = null;
finvo_run_halting( array( $admin_settings, 'ajax_test_connection' ) );
finvo_assert_same( false, $GLOBALS['finvo_test_state']['last_json']['success'] ?? null, 'Non-admin rejected from ajax_test_connection' );
finvo_assert_same( 403, $GLOBALS['finvo_test_state']['last_json']['status'] ?? 0, 'Non-admin receives 403 on ajax_test_connection' );

$GLOBALS['finvo_test_state']['last_json'] = null;
finvo_run_halting( array( $order_admin, 'ajax_issue_invoice' ) );
finvo_assert_same( 403, $GLOBALS['finvo_test_state']['last_json']['status'] ?? 0, 'Non-admin receives 403 on ajax_issue_invoice' );

$GLOBALS['finvo_test_state']['caps']['manage_woocommerce'] = true;
$_POST                                                     = array(
	'nonce'      => wp_create_nonce( 'finvo_wc_admin' ),
	'api_url'    => 'https://api.finvo.pl',
	'api_key'    => '',
	'company_id' => 'comp_777',
);
$_REQUEST                                                  = $_POST;
$GLOBALS['finvo_test_state']['last_json']                  = null;
finvo_run_halting( array( $admin_settings, 'ajax_test_connection' ) );
finvo_assert_same( true, $GLOBALS['finvo_test_state']['last_json']['success'] ?? false, 'Admin ajax_test_connection succeeds' );
finvo_assert_same( 'Finvo Test Sp. z o.o.', $GLOBALS['finvo_test_state']['last_json']['data']['company_name'] ?? '', 'ajax_test_connection returns company name' );
finvo_assert_same( 1, $GLOBALS['finvo_test_state']['last_json']['data']['templates_count'] ?? 0, 'ajax_test_connection returns template count' );

ob_start();
$admin_settings->render_settings_page();
$settings_html = (string) ob_get_clean();
finvo_assert( str_contains( $settings_html, 'finvo-wc-test-connection' ), 'Settings page renders Test Connection button' );
finvo_assert( str_contains( $settings_html, 'Finvo Test Sp. z o.o.' ), 'Settings page displays synced company info' );
finvo_assert( str_contains( $settings_html, 'PL61109010140000071219812874' ), 'Settings page displays synced bank accounts' );

$_POST = array(
	'finvo_wc_settings_nonce' => wp_create_nonce( 'finvo_wc_save_settings' ),
	'finvo_wc'                => array(
		'api_url'                        => 'https://api.finvo.pl',
		'api_key'                        => '',
		'company_id'                     => 'comp_777',
		'default_document_kind'          => 'VAT',
		'template_id'                    => 'tpl_1',
		'bank_account_id'                => 'ba_1',
		'auto_vat_on_processing'         => 'yes',
		'auto_vat_on_completed'          => 'yes',
		'auto_correction_on_refund'      => 'yes',
		'auto_send_ksef'                 => 'yes',
		'auto_detect_oss'                => 'yes',
		'auto_create_client'             => 'yes',
		'auto_match_sku'                 => 'yes',
		'checkout_nip_enabled'           => 'yes',
		'checkout_want_invoice_checkbox' => 'yes',
		'customer_pdf_download'          => 'yes',
		'email_pdf_link'                 => 'yes',
	),
);
$admin_settings->save_settings();
finvo_assert_same( 'fnv_test_secret_9999', Finvo_WC_Settings::get( 'api_key' ), 'save_settings preserves existing API key when input left blank' );
finvo_assert_same( 'tpl_1', Finvo_WC_Settings::get( 'template_id' ), 'save_settings saves selected template_id' );
finvo_assert_same( 'ba_1', Finvo_WC_Settings::get( 'bank_account_id' ), 'save_settings saves selected bank_account_id' );

$_POST = array(
	'nonce'      => wp_create_nonce( 'finvo_wc_admin' ),
	'order_id'   => '10401',
	'invoice_id' => 'inv_001',
);
$_REQUEST = $_POST;
$GLOBALS['finvo_test_state']['last_json'] = null;
finvo_run_halting( array( $order_admin, 'ajax_refresh_ksef' ) );
finvo_assert_same( true, $GLOBALS['finvo_test_state']['last_json']['success'] ?? false, 'Admin ajax_refresh_ksef succeeds' );

$GLOBALS['finvo_test_state']['last_json'] = null;
finvo_run_halting( array( $order_admin, 'ajax_send_email' ) );
finvo_assert_same( true, $GLOBALS['finvo_test_state']['last_json']['success'] ?? false, 'Admin ajax_send_email succeeds' );

$b2b_order->update_meta_data( Finvo_WC_Invoice_Service::META_LAST_ERROR, '<script>alert(1)</script>' );
ob_start();
$order_admin->render_order_metabox( $b2b_order );
$metabox_html = (string) ob_get_clean();
finvo_assert( str_contains( $metabox_html, 'FV/2026/11/001' ), 'Metabox renders invoice number' );
finvo_assert( str_contains( $metabox_html, '5261040828-20261110-ABCDEF123456-01' ), 'Metabox renders KSeF number' );
finvo_assert( str_contains( $metabox_html, 'KOR/2026/11/001' ), 'Metabox renders correction number' );
finvo_assert( ! str_contains( $metabox_html, '<script>' ) && str_contains( $metabox_html, '&lt;script&gt;' ), 'Metabox escapes HTML in error notice' );
$b2b_order->delete_meta_data( Finvo_WC_Invoice_Service::META_LAST_ERROR );

$columns = $order_admin->add_order_column( array( 'order_number' => 'Order', 'order_status' => 'Status', 'order_total' => 'Total' ) );
finvo_assert( array_key_exists( 'finvo_invoice', $columns ), 'Order column finvo_invoice registered' );
ob_start();
$order_admin->render_hpos_order_column( 'finvo_invoice', $b2b_order );
$col_html = (string) ob_get_clean();
finvo_assert( str_contains( $col_html, 'FV/2026/11/001' ) && str_contains( $col_html, 'KSeF: Zaakceptowana' ), 'Order column renders invoice number and KSeF badge' );

$bulk_order = finvo_make_b2b_order( 10420 );
$redirect   = $order_admin->handle_bulk_action( 'https://sklep.example.test/wp-admin/admin.php?page=wc-orders', 'finvo_wc_bulk_issue_vat', array( 10420 ) );
finvo_assert( str_contains( $redirect, 'finvo_bulk_issued=1' ) && str_contains( $redirect, 'finvo_bulk_failed=0' ), 'Bulk action issues VAT invoice and updates redirect query args' );

$frontend = new Finvo_WC_Frontend( $client, $service );
$actions  = $frontend->add_my_account_order_action( array(), $b2b_order );
finvo_assert( isset( $actions['finvo_pdf']['url'] ) && str_contains( $actions['finvo_pdf']['url'], 'order_key=wc_order_secret_10401' ), 'My Account action includes order_key PDF download URL' );

ob_start();
$frontend->render_thankyou_documents( 10401 );
$frontend->render_order_details_documents( $b2b_order );
$thankyou_html = (string) ob_get_clean();
finvo_assert_same( 1, substr_count( $thankyou_html, 'woocommerce-finvo-documents' ), 'Thank you and order details deduplicate document block' );
finvo_assert( str_contains( $thankyou_html, '5261040828-20261110-ABCDEF123456-01' ), 'Thank you displays KSeF number' );

ob_start();
$frontend->render_email_documents( $b2b_order, false, true, null );
$email_text = (string) ob_get_clean();
finvo_assert( str_contains( $email_text, 'FV/2026/11/001' ) && str_contains( $email_text, 'finvo_wc_download_pdf' ), 'Plain text email renders invoice number and PDF link' );

$GLOBALS['finvo_test_state']['caps']['manage_woocommerce'] = false;
$GLOBALS['finvo_test_state']['current_user']               = 0;

$unauth_res = $frontend->authorize_and_fetch_pdf( 10401, 'inv_001', '', '' );
finvo_assert( is_wp_error( $unauth_res ) && 'finvo_pdf_forbidden' === $unauth_res->get_error_code(), 'PDF proxy blocks unauthorized guest' );

$wrong_key_res = $frontend->authorize_and_fetch_pdf( 10401, 'inv_001', '', 'wrong_key' );
finvo_assert( is_wp_error( $wrong_key_res ) && 'finvo_pdf_forbidden' === $wrong_key_res->get_error_code(), 'PDF proxy blocks wrong order_key' );

$GLOBALS['finvo_test_state']['current_user'] = 999;
$other_user_res                              = $frontend->authorize_and_fetch_pdf( 10401, 'inv_001', wp_create_nonce( 'finvo_wc_download_pdf_10401' ), '' );
finvo_assert( is_wp_error( $other_user_res ) && 'finvo_pdf_forbidden' === $other_user_res->get_error_code(), 'PDF proxy blocks unrelated logged-in user' );

$GLOBALS['finvo_test_state']['current_user'] = 0;
$idor_res                                    = $frontend->authorize_and_fetch_pdf( 10401, 'inv_other_customer_999', '', 'wc_order_secret_10401' );
finvo_assert( is_wp_error( $idor_res ) && 'finvo_pdf_invoice_mismatch' === $idor_res->get_error_code(), 'PDF proxy blocks IDOR invoice_id mismatch even with valid order_key' );

$_GET = array(
	'order_id'   => '10401',
	'invoice_id' => 'inv_001',
	'order_key'  => 'wc_order_secret_10401',
);
ob_start();
$frontend->handle_pdf_download();
$streamed_pdf = (string) ob_get_clean();
finvo_assert( str_starts_with( $streamed_pdf, '%PDF-1.4' ), 'PDF proxy streams binary PDF for valid order_key and owned invoice_id' );

$corr_pdf = $frontend->authorize_and_fetch_pdf( 10401, 'kor_001', '', 'wc_order_secret_10401' );
finvo_assert( ! is_wp_error( $corr_pdf ) && str_starts_with( (string) ( $corr_pdf['body'] ?? '' ), '%PDF' ), 'PDF proxy allows owned correction invoice ID' );

$GLOBALS['finvo_test_state']['caps']['manage_woocommerce'] = true;
$GLOBALS['finvo_test_state']['current_user']               = 1;
$admin_pdf                                                 = $frontend->authorize_and_fetch_pdf( 10401, 'prof_001', wp_create_nonce( 'finvo_wc_download_pdf_10401' ), '' );
finvo_assert( ! is_wp_error( $admin_pdf ) && str_starts_with( (string) ( $admin_pdf['body'] ?? '' ), '%PDF' ), 'PDF proxy allows shop manager with valid nonce' );

$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( FINVO_WC_DIR, \FilesystemIterator::SKIP_DOTS ) );
foreach ( $iterator as $file_info ) {
	if ( ! $file_info->isFile() ) {
		continue;
	}
	$full_path = $file_info->getPathname();
	$rel_path  = str_replace( '\\', '/', substr( $full_path, strlen( FINVO_WC_DIR ) ) );
	if ( str_starts_with( $rel_path, 'dist/' ) ) {
		continue;
	}

	$content = (string) file_get_contents( $full_path );
	$has_typographic_dash = str_contains( $content, "\u{2014}" ) || str_contains( $content, "\u{2013}" );
	finvo_assert( ! $has_typographic_dash, 'Zero em/en dashes in ' . $rel_path );

	$ext = strtolower( $file_info->getExtension() );
	if ( 'php' === $ext ) {
		$tokens   = token_get_all( $content );
		$comments = array();
		foreach ( $tokens as $token ) {
			if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				if ( 'finvo-for-woocommerce.php' === $rel_path && T_DOC_COMMENT === $token[0] && str_contains( $token[1], 'Plugin Name:' ) ) {
					continue;
				}
				$comments[] = $token[2];
			}
		}
		finvo_assert( empty( $comments ), 'Zero PHP comments in ' . $rel_path );
	} elseif ( in_array( $ext, array( 'js', 'mjs', 'css' ), true ) ) {
		$has_block_comment = str_contains( $content, '/*' );
		$has_line_comment  = 'css' !== $ext && 1 === preg_match( '/(^|[^:])\/\//m', $content );
		finvo_assert( ! $has_block_comment && ! $has_line_comment, 'Zero comments in ' . $rel_path );
	}
}

echo "Finvo for WooCommerce test summary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
