<?php
/**
 * Plugin Name: Finvo for WooCommerce
 * Plugin URI: https://finvo.pl/integracje
 * Description: Automatyczne wystawianie faktur VAT, proform, korekt i wysylka do KSeF 2.0 z WooCommerce przez API Finvo.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Tested up to: 6.7
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * Author: Finvo
 * Author URI: https://finvo.pl
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: finvo-for-woocommerce
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FINVO_WC_VERSION', '1.0.0' );
define( 'FINVO_WC_FILE', __FILE__ );
define( 'FINVO_WC_DIR', plugin_dir_path( __FILE__ ) );
define( 'FINVO_WC_URL', plugin_dir_url( __FILE__ ) );
define( 'FINVO_WC_TEXT_DOMAIN', 'finvo-for-woocommerce' );

function finvo_wc_declare_compatibility(): void {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FINVO_WC_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', FINVO_WC_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'finvo_wc_declare_compatibility' );

function finvo_wc_missing_woocommerce_notice(): void {
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'Wtyczka Finvo for WooCommerce wymaga aktywnej wtyczki WooCommerce.', 'finvo-for-woocommerce' );
	echo '</p></div>';
}

function finvo_wc_bootstrap(): void {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'finvo_wc_missing_woocommerce_notice' );
		return;
	}

	$required_files = array(
		FINVO_WC_DIR . 'includes/class-finvo-wc-settings.php',
		FINVO_WC_DIR . 'includes/class-finvo-wc-nip-validator.php',
		FINVO_WC_DIR . 'includes/class-finvo-wc-api-client.php',
		FINVO_WC_DIR . 'includes/class-finvo-wc-order-mapper.php',
		FINVO_WC_DIR . 'includes/class-finvo-wc-invoice-service.php',
		FINVO_WC_DIR . 'includes/class-finvo-wc-checkout.php',
	);

	foreach ( $required_files as $file_path ) {
		require_once $file_path;
	}

	$optional_files = array(
		FINVO_WC_DIR . 'includes/class-finvo-wc-frontend.php',
		FINVO_WC_DIR . 'includes/class-finvo-wc-admin-settings.php',
		FINVO_WC_DIR . 'includes/class-finvo-wc-order-admin.php',
	);

	foreach ( $optional_files as $file_path ) {
		if ( file_exists( $file_path ) ) {
			require_once $file_path;
		}
	}

	$api_client      = new Finvo_WC_Api_Client();
	$order_mapper    = new Finvo_WC_Order_Mapper();
	$invoice_service = new Finvo_WC_Invoice_Service( $api_client, $order_mapper );
	$checkout        = new Finvo_WC_Checkout();

	$invoice_service->register_hooks();
	$checkout->register_hooks();

	if ( class_exists( 'Finvo_WC_Frontend' ) ) {
		$frontend = new Finvo_WC_Frontend( $api_client, $invoice_service );
		$frontend->register_hooks();
	}

	if ( is_admin() ) {
		if ( class_exists( 'Finvo_WC_Admin_Settings' ) ) {
			$admin_settings = new Finvo_WC_Admin_Settings();
			$admin_settings->register_hooks();
		}

		if ( class_exists( 'Finvo_WC_Order_Admin' ) ) {
			$order_admin = new Finvo_WC_Order_Admin( $invoice_service );
			$order_admin->register_hooks();
		}
	}
}
add_action( 'plugins_loaded', 'finvo_wc_bootstrap' );
