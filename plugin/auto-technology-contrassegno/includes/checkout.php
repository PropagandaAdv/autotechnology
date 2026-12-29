<?php
/**
 * Importo mostrato accanto al metodo di pagamento: checkout a blocchi, classico e "paga ordine".
 */

defined( 'ABSPATH' ) || exit;

/** Testo semplice di un importo, es. "5,00 €". */
function atc_plain_price( $amount ) {
	return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
}

/** Importo come lo vede il cliente (con IVA solo se il negozio mostra i prezzi ivati). */
function atc_display_amount( $amount ) {
	$s = atc_settings();
	if ( $amount > 0 && 'yes' === $s['taxable'] && wc_tax_enabled() && 'incl' === get_option( 'woocommerce_tax_display_cart' ) ) {
		$amount += array_sum( WC_Tax::calc_tax( $amount, WC_Tax::get_rates( $s['tax_class'] ), false ) );
	}
	return $amount;
}

/** array( breve, riga ) da mostrare prima della scelta; stringhe vuote se non c'e supplemento. */
function atc_preview() {
	$empty = array( '', '' );
	$order = atc_pay_order();

	if ( $order ) {
		if ( ! atc_order_allows_cod( $order ) ) {
			return $empty;
		}
		$amount = atc_order_amount( $order );
	} else {
		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			return $empty;
		}
		$amount = atc_cart_amount();
	}
	if ( $amount <= 0 ) {
		return $empty;
	}

	$price = atc_plain_price( atc_display_amount( $amount ) );
	$short = '+' . $price;
	$line  = atc_settings()['label'] . ': ' . $price;

	// Nella pagina "paga ordine" il riepilogo non si ricalcola: si indica il totale finale.
	if ( $order ) {
		$total = (float) $order->get_total() + atc_display_amount( $amount );
		foreach ( $order->get_fees() as $fee ) {
			if ( 'yes' === $fee->get_meta( ATC_META ) ) {
				$total -= (float) $fee->get_total() + (float) $fee->get_total_tax();
			}
		}
		/* translators: %s: totale dell'ordine con il supplemento. */
		$line .= '. ' . sprintf( __( 'Totale con contrassegno: %s', 'auto-technology-contrassegno' ), atc_plain_price( $total ) );
	}
	return array( $short, $line );
}

/* Checkout classico e "paga ordine": il titolo salvato sull'ordine non cambia. */
add_filter(
	'woocommerce_gateway_icon',
	function ( $icon, $id ) {
		if ( ATC_GATEWAY !== $id || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $icon;
		}
		$short = atc_preview()[0];
		return $short ? ' <span class="atc-importo">(' . esc_html( $short ) . ')</span>' . $icon : $icon;
	},
	10,
	2
);
add_filter(
	'woocommerce_gateway_description',
	function ( $description, $id ) {
		if ( ATC_GATEWAY !== $id || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $description;
		}
		$line = atc_preview()[1];
		return $line ? $description . '<p class="atc-riga">' . esc_html( $line ) . '</p>' : $description;
	},
	10,
	2
);

/* Checkout classico: cambiando metodo si usa l'aggiornamento standard di WooCommerce. */
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( is_checkout() && ! is_wc_endpoint_url() ) {
			wp_register_script( 'atc-classico', false, array( 'jquery', 'wc-checkout' ), ATC_VERSION, true );
			wp_enqueue_script( 'atc-classico' );
			wp_add_inline_script( 'atc-classico', "jQuery(function($){\$('form.checkout').on('change','input[name=\"payment_method\"]',function(){\$(document.body).trigger('update_checkout');});});" );
		}
	}
);

/* Checkout a blocchi: il testo arriva con il carrello dal server, quindi si aggiorna da solo. */
add_action(
	'woocommerce_blocks_loaded',
	'atc_register_store_data'
);
if ( did_action( 'woocommerce_blocks_loaded' ) ) {
	atc_register_store_data();
}

function atc_register_store_data() {
	static $done = false;
	if ( $done || ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
		return;
	}
	$done = true;
	// Il checkout a blocchi comunica il metodo solo quando cambia: questo serve per la scelta iniziale.
	woocommerce_store_api_register_update_callback(
		array(
			'namespace' => 'auto-technology-contrassegno',
			'callback'  => function ( $data ) {
				if ( WC()->session && isset( $data['metodo'] ) && is_string( $data['metodo'] ) ) {
					WC()->session->set( 'chosen_payment_method', sanitize_key( $data['metodo'] ) );
				}
			},
		)
	);
	woocommerce_store_api_register_endpoint_data(
		array(
			'endpoint'        => 'cart',
			'namespace'       => 'auto-technology-contrassegno',
			'data_callback'   => function () {
				list( $short, $line ) = atc_preview();
				return array(
					'breve'  => $short,
					'riga'   => $line,
					'metodo' => atc_chosen_method(),
				);
			},
			'schema_callback' => function () {
				return array(
					'breve'  => array(
						'type'     => 'string',
						'readonly' => true,
					),
					'riga'   => array(
						'type'     => 'string',
						'readonly' => true,
					),
					'metodo' => array(
						'type'     => 'string',
						'readonly' => true,
					),
				);
			},
			'schema_type'     => ARRAY_A,
		)
	);
}

add_action(
	'woocommerce_blocks_enqueue_checkout_block_scripts_after',
	function () {
		wp_enqueue_script(
			'atc-blocchi',
			plugins_url( 'assets/checkout-blocks.js', ATC_FILE ),
			array( 'wc-blocks-registry', 'wc-blocks-checkout', 'wc-payment-method-cod', 'wp-element', 'wp-data' ),
			ATC_VERSION,
			true
		);
	}
);
