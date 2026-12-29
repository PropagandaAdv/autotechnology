<?php
/**
 * Plugin Name: Auto Technology - Supplemento contrassegno
 * Description: Aggiunge un supplemento configurabile quando il cliente sceglie il pagamento alla consegna (WooCommerce > Contrassegno).
 * Version: 1.0.0
 * Author: Propaganda Adv
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 * Text Domain: auto-technology-contrassegno
 */

defined( 'ABSPATH' ) || exit;

define( 'ATC_FILE', __FILE__ );
define( 'ATC_VERSION', '1.0.0' );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ATC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', ATC_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		load_plugin_textdomain( 'auto-technology-contrassegno', false, dirname( plugin_basename( ATC_FILE ) ) . '/languages' );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-error"><p>' . esc_html__( 'Supplemento contrassegno: WooCommerce non è attivo, il plugin non fa nulla.', 'auto-technology-contrassegno' ) . '</p></div>';
					}
				}
			);
			return;
		}

		require __DIR__ . '/includes/calcolo.php';
		require __DIR__ . '/includes/checkout.php';
		if ( is_admin() ) {
			require __DIR__ . '/includes/impostazioni.php';
		}
	}
);
