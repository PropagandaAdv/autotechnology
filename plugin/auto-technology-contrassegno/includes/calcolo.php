<?php
/**
 * Regole del supplemento: importo, disponibilita del contrassegno, riga commissione.
 */

defined( 'ABSPATH' ) || exit;

const ATC_OPTION  = 'atc_settings';
const ATC_GATEWAY = 'cod';
const ATC_META    = '_atc_contrassegno';

function atc_defaults() {
	return array(
		'enabled'   => 'no',
		'label'     => __( 'Supplemento contrassegno', 'auto-technology-contrassegno' ),
		'type'      => 'fixed', // fixed | percent | both.
		'fixed'     => '',
		'percent'   => '',
		'min'       => '',
		'max'       => '',
		'base'      => 'products', // products | products_shipping.
		'free_over' => '',
		'max_order' => '',
		'methods'   => array(), // "flat_rate:4" => array( 'cod' => 'yes', 'fee' => 'yes' ).
		'taxable'   => 'no',
		'tax_class' => '',
	);
}

function atc_settings() {
	$settings = wp_parse_args( (array) get_option( ATC_OPTION, array() ), atc_defaults() );
	if ( '' === trim( $settings['label'] ) ) {
		$settings['label'] = atc_defaults()['label'];
	}
	return $settings;
}

/** Regola di una spedizione: chi non e configurata ammette il contrassegno con supplemento. */
function atc_method_rule( $rate_id, $key ) {
	$methods = atc_settings()['methods'];
	return ! isset( $methods[ $rate_id ][ $key ] ) || 'yes' === $methods[ $rate_id ][ $key ];
}

/** Falso se anche una sola delle spedizioni scelte esclude il contrassegno. */
function atc_shipping_allows_cod( array $rate_ids ) {
	foreach ( $rate_ids as $rate_id ) {
		if ( ! atc_method_rule( $rate_id, 'cod' ) ) {
			return false;
		}
	}
	return true;
}

/** Vero se almeno una delle spedizioni scelte prevede il supplemento (o non c'e spedizione). */
function atc_shipping_has_fee( array $rate_ids ) {
	foreach ( $rate_ids as $rate_id ) {
		if ( atc_method_rule( $rate_id, 'fee' ) ) {
			return true;
		}
	}
	return ! $rate_ids;
}

/**
 * Importo del supplemento, arrotondato a 2 decimali.
 *
 * @param float $products Prodotti al netto degli sconti.
 * @param float $shipping Costo di spedizione.
 * @param array $rate_ids Spedizioni scelte.
 */
function atc_amount( $products, $shipping, array $rate_ids ) {
	$s = atc_settings();
	if ( 'yes' !== $s['enabled'] || $products <= 0 || ! atc_shipping_has_fee( $rate_ids ) ) {
		return 0.0;
	}
	if ( '' !== $s['free_over'] && round( $products, 2 ) > (float) $s['free_over'] ) {
		return 0.0;
	}
	$amount = 0.0;
	if ( 'percent' !== $s['type'] ) {
		$amount += (float) $s['fixed'];
	}
	if ( 'fixed' !== $s['type'] ) {
		$base    = $products + ( 'products_shipping' === $s['base'] ? $shipping : 0 );
		$amount += $base * (float) $s['percent'] / 100;
	}
	// Senza un importo impostato il supplemento resta spento: il minimo da solo non lo accende.
	if ( $amount <= 0 ) {
		return 0.0;
	}
	if ( '' !== $s['min'] ) {
		$amount = max( $amount, (float) $s['min'] );
	}
	if ( '' !== $s['max'] ) {
		$amount = min( $amount, (float) $s['max'] );
	}
	return round( $amount, 2 );
}

/** Spedizioni scelte nel carrello, come "metodo:istanza". */
function atc_cart_rate_ids() {
	$cart = WC()->cart;
	if ( ! $cart || ! WC()->session || ! $cart->needs_shipping() ) {
		return array();
	}
	return array_values( array_filter( (array) WC()->session->get( 'chosen_shipping_methods' ), 'is_string' ) );
}

function atc_cart_amount() {
	$cart = WC()->cart;
	return atc_amount( (float) $cart->get_cart_contents_total(), (float) $cart->get_shipping_total(), atc_cart_rate_ids() );
}

function atc_cart_allows_cod() {
	$max = atc_settings()['max_order'];
	if ( ! atc_shipping_allows_cod( atc_cart_rate_ids() ) ) {
		return false;
	}
	if ( '' === $max ) {
		return true;
	}
	$cart  = WC()->cart;
	$total = (float) $cart->get_cart_contents_total() + (float) $cart->get_cart_contents_tax()
		+ (float) $cart->get_shipping_total() + (float) $cart->get_shipping_tax();
	return round( $total, 2 ) <= (float) $max;
}

/** Dati di un ordine esistente usati per il calcolo (senza il nostro supplemento). */
function atc_order_data( WC_Order $order ) {
	$products = 0.0;
	$tax      = 0.0;
	foreach ( $order->get_items() as $item ) {
		$products += (float) $item->get_total();
		$tax      += (float) $item->get_total_tax();
	}
	$rate_ids = array();
	foreach ( $order->get_shipping_methods() as $item ) {
		$rate_ids[] = $item->get_method_id() . ':' . $item->get_instance_id();
	}
	$shipping = (float) $order->get_shipping_total();
	return array(
		'products' => $products,
		'shipping' => $shipping,
		'rate_ids' => $rate_ids,
		'total'    => round( $products + $tax + $shipping + (float) $order->get_shipping_tax(), 2 ),
	);
}

function atc_order_amount( WC_Order $order ) {
	$data = atc_order_data( $order );
	return atc_amount( $data['products'], $data['shipping'], $data['rate_ids'] );
}

function atc_order_allows_cod( WC_Order $order ) {
	$data = atc_order_data( $order );
	$max  = atc_settings()['max_order'];
	return atc_shipping_allows_cod( $data['rate_ids'] ) && ( '' === $max || $data['total'] <= (float) $max );
}

/** Ordine della pagina "paga ordine", se la richiesta e quella. */
function atc_pay_order() {
	if ( ! is_wc_endpoint_url( 'order-pay' ) ) {
		return null;
	}
	$order = wc_get_order( absint( get_query_var( 'order-pay' ) ) );
	return $order instanceof WC_Order ? $order : null;
}

/** Metodo di pagamento inviato con la richiesta in corso (Store API), se c'e. */
function atc_request_payment_method( $value = null ) {
	static $method = null;
	if ( null !== $value ) {
		$method = '' === $value ? null : $value;
	}
	return $method;
}

/*
 * Quando il checkout a blocchi invia l'ordine, WooCommerce ricalcola il carrello prima di salvare in
 * sessione il metodo ricevuto: senza questo passaggio il calcolo userebbe la scelta precedente.
 */
add_filter(
	'rest_request_before_callbacks',
	function ( $response, $handler, $request ) {
		if ( preg_match( '#^/wc/store(/v\d+)?/checkout#', $request->get_route() ) && in_array( $request->get_method(), array( 'POST', 'PUT', 'PATCH' ), true ) ) {
			$method = $request->get_param( 'payment_method' );
			atc_request_payment_method( is_string( $method ) ? sanitize_key( $method ) : '' );
		}
		return $response;
	},
	10,
	3
);

function atc_chosen_method() {
	$method = atc_request_payment_method();
	if ( null === $method ) {
		$method = WC()->session ? (string) WC()->session->get( 'chosen_payment_method' ) : '';
	}
	return $method;
}

/* La commissione viene ricreata da zero a ogni calcolo del carrello: non puo duplicarsi. */
add_action(
	'woocommerce_cart_calculate_fees',
	function ( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		if ( ATC_GATEWAY !== atc_chosen_method() || ! atc_cart_allows_cod() ) {
			return;
		}
		$amount = atc_cart_amount();
		if ( $amount > 0 ) {
			$s = atc_settings();
			$cart->add_fee( $s['label'], $amount, 'yes' === $s['taxable'], $s['tax_class'] );
		}
	},
	20
);

/* Segna la riga sull'ordine per poterla riconoscere in seguito. */
add_action(
	'woocommerce_checkout_create_order_fee_item',
	function ( $item, $fee_key, $fee ) {
		if ( isset( $fee->name ) && atc_settings()['label'] === $fee->name ) {
			$item->add_meta_data( ATC_META, 'yes', true );
		}
	},
	10,
	3
);

/* Il contrassegno sparisce se la spedizione o l'importo dell'ordine non lo consentono. */
add_filter(
	'woocommerce_available_payment_gateways',
	function ( $gateways ) {
		if ( ! isset( $gateways[ ATC_GATEWAY ] ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $gateways;
		}
		$order = atc_pay_order();
		if ( $order ) {
			$allowed = atc_order_allows_cod( $order );
		} else {
			$allowed = ! WC()->cart || WC()->cart->is_empty() || atc_cart_allows_cod();
		}
		if ( ! $allowed ) {
			unset( $gateways[ ATC_GATEWAY ] );
		}
		return $gateways;
	}
);

/** Allinea la riga supplemento di un ordine gia esistente al metodo di pagamento scelto. */
function atc_sync_order( WC_Order $order, $method ) {
	$target  = ATC_GATEWAY === $method && atc_order_allows_cod( $order ) ? atc_order_amount( $order ) : 0.0;
	$current = array();
	foreach ( $order->get_fees() as $id => $fee ) {
		if ( 'yes' === $fee->get_meta( ATC_META ) ) {
			$current[ $id ] = round( (float) $fee->get_total(), 2 );
		}
	}
	if ( ( $target <= 0 && ! $current ) || ( 1 === count( $current ) && reset( $current ) === $target ) ) {
		return;
	}
	foreach ( array_keys( $current ) as $id ) {
		$order->remove_item( $id );
	}
	if ( $target > 0 ) {
		$s    = atc_settings();
		$item = new WC_Order_Item_Fee();
		$item->set_name( $s['label'] );
		$item->set_amount( (string) $target );
		$item->set_total( (string) $target );
		$item->set_tax_status( 'yes' === $s['taxable'] ? 'taxable' : 'none' );
		$item->set_tax_class( $s['tax_class'] );
		$item->add_meta_data( ATC_META, 'yes', true );
		$order->add_item( $item );
	}
	$order->calculate_totals( wc_tax_enabled() );
	$order->save();
}

/* Pagina "paga ordine": WooCommerce ha gia verificato nonce, chiave e stato dell'ordine. */
add_action(
	'woocommerce_before_pay_action',
	function ( $order ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$method = isset( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : '';
		atc_sync_order( $order, $method );
	}
);

/* Stessa cosa per il pagamento di un ordine esistente tramite Store API. */
add_action(
	'woocommerce_rest_checkout_process_payment_with_context',
	function ( $context ) {
		if ( $context->order instanceof WC_Order && ! $context->order->has_status( 'checkout-draft' ) ) {
			atc_sync_order( $context->order, $context->payment_method );
		}
	},
	5
);
