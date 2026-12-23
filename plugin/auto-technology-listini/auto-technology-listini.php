<?php
/**
 * Plugin Name: Auto Technology - Listini per cliente
 * Description: Assegna a ogni cliente uno dei listini importati da Danea Easyfatt e mostra il prezzo predefinito barrato in rosso accanto al prezzo del cliente.
 * Version: 1.1.0
 * Author: Propaganda Adv
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

const ATL_USER_KEY = 'atl_listino';

/** Listino assegnato all'utente corrente (1-9), 0 se nessuno. */
function atl_user_listino() {
	$user_id = get_current_user_id();
	return $user_id ? absint( get_user_meta( $user_id, ATL_USER_KEY, true ) ) : 0;
}

/** I prezzi si cambiano solo nel negozio, mai nelle schermate di amministrazione. */
function atl_active() {
	return ( ! is_admin() || wp_doing_ajax() ) && atl_user_listino() > 0;
}

/** Prezzo netto di un prodotto in un listino, null se il prodotto non lo ha. */
function atl_price( $product, $listino ) {
	$value = $product->get_meta( 'meta_product_netprice' . $listino );
	if ( '' === $value && $product->get_parent_id() ) {
		$value = get_post_meta( $product->get_parent_id(), 'meta_product_netprice' . $listino, true );
	}
	return is_numeric( $value ) && $value > 0 ? (string) $value : null;
}

/** Netto del cliente, oppure il prezzo originale se il listino manca. */
function atl_filter_price( $price, $product ) {
	if ( ! atl_active() ) {
		return $price;
	}
	$net = atl_price( $product, atl_user_listino() );
	return null === $net ? $price : $net;
}

foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_variation_get_price', 'woocommerce_variation_prices_price' ) as $atl_hook ) {
	add_filter( $atl_hook, 'atl_filter_price', 99, 2 );
}
add_filter(
	'woocommerce_get_variation_prices_hash',
	function ( $hash ) {
		$hash[] = atl_active() ? atl_user_listino() : 0;
		return $hash;
	}
);

/**
 * Prezzo predefinito del sito barrato in rosso e, di fianco, quello del listino del cliente.
 * Il prezzo predefinito resta il "prezzo di listino" di WooCommerce, quindi anche il carrello lo barra.
 */
add_filter(
	'woocommerce_get_price_html',
	function ( $html, $product ) {
		if ( ! atl_active() ) {
			return $html;
		}
		$net     = atl_price( $product, atl_user_listino() );
		$default = $product->get_price( 'edit' );
		if ( null === $net || '' === $default ) {
			return $html;
		}
		$old = wc_get_price_to_display( $product, array( 'price' => (float) $default ) );
		$new = wc_get_price_to_display( $product, array( 'price' => (float) $net ) );
		if ( wc_price( $old ) === wc_price( $new ) ) {
			return $html;
		}
		return '<del class="atl-old">' . wc_price( $old ) . '</del> <ins class="atl-new">' . wc_price( $new ) . '</ins>' . $product->get_price_suffix( $net );
	},
	99,
	2
);

add_action(
	'wp_head',
	function () {
		if ( atl_active() ) {
			echo '<style>del.atl-old,del.atl-old .amount,.wc-block-cart del,.wc-block-checkout del,.wc-block-components-product-price del{color:#c00!important;opacity:1!important;text-decoration:line-through!important;text-decoration-color:#c00!important}del.atl-old{margin-right:.5em}ins.atl-new{text-decoration:none!important;background:none!important;color:inherit;font:inherit}</style>';
		}
	}
);

/* Scelta del listino nel profilo utente (solo per chi gestisce il negozio). */
function atl_profile_field( $user ) {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$current = absint( get_user_meta( $user->ID, ATL_USER_KEY, true ) );
	?>
	<h2>Listino prezzi</h2>
	<table class="form-table">
		<tr>
			<th><label for="atl_listino">Listino del cliente</label></th>
			<td>
				<select name="atl_listino" id="atl_listino">
					<option value="0">Predefinito del sito</option>
					<?php for ( $i = 1; $i <= 9; $i++ ) : ?>
						<option value="<?php echo (int) $i; ?>" <?php selected( $current, $i ); ?>>Listino <?php echo (int) $i; ?></option>
					<?php endfor; ?>
				</select>
				<?php wp_nonce_field( 'atl_save_' . $user->ID, 'atl_nonce' ); ?>
			</td>
		</tr>
	</table>
	<?php
}
add_action( 'show_user_profile', 'atl_profile_field' );
add_action( 'edit_user_profile', 'atl_profile_field' );

function atl_save_profile( $user_id ) {
	if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_user', $user_id ) ) {
		return;
	}
	if ( ! isset( $_POST['atl_nonce'], $_POST['atl_listino'] )
		|| ! wp_verify_nonce( sanitize_key( $_POST['atl_nonce'] ), 'atl_save_' . $user_id ) ) {
		return;
	}
	update_user_meta( $user_id, ATL_USER_KEY, min( 9, absint( $_POST['atl_listino'] ) ) );
}
add_action( 'personal_options_update', 'atl_save_profile' );
add_action( 'edit_user_profile_update', 'atl_save_profile' );

/* Colonna "Listino" nell'elenco utenti. */
add_filter(
	'manage_users_columns',
	function ( $columns ) {
		$columns['atl_listino'] = 'Listino';
		return $columns;
	}
);
add_filter(
	'manage_users_custom_column',
	function ( $output, $column, $user_id ) {
		if ( 'atl_listino' !== $column ) {
			return $output;
		}
		$listino = absint( get_user_meta( $user_id, ATL_USER_KEY, true ) );
		return $listino ? (string) $listino : '—';
	},
	10,
	3
);

/* Annota sull'ordine il listino usato. */
function atl_note_order( $order ) {
	$order = wc_get_order( $order );
	if ( ! $order || ! $order->get_customer_id() ) {
		return;
	}
	$listino = absint( get_user_meta( $order->get_customer_id(), ATL_USER_KEY, true ) );
	if ( $listino && ! $order->get_meta( '_atl_listino' ) ) {
		$order->update_meta_data( '_atl_listino', $listino );
		$order->save();
		$order->add_order_note( 'Prezzi del listino ' . $listino . '.' );
	}
}
add_action( 'woocommerce_checkout_order_processed', 'atl_note_order' );
add_action( 'woocommerce_store_api_checkout_order_processed', 'atl_note_order' );
