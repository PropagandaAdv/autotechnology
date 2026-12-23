<?php
/**
 * Plugin Name: Auto Technology - Listini per cliente
 * Description: Assegna a ogni cliente uno dei listini importati da Danea Easyfatt e mostra il prezzo netto, con il listino pieno barrato.
 * Version: 1.0.0
 * Author: Propaganda Adv
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

const ATL_USER_KEY    = 'atl_listino';
const ATL_FULL_OPTION = 'atl_listino_pieno';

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

/** Listino pieno (quello barrato): solo se configurato e più alto del netto. */
function atl_filter_regular( $price, $product ) {
	if ( ! atl_active() ) {
		return $price;
	}
	$net = atl_price( $product, atl_user_listino() );
	if ( null === $net ) {
		return $price;
	}
	$full_list = absint( get_option( ATL_FULL_OPTION, 0 ) );
	$full      = $full_list ? atl_price( $product, $full_list ) : null;
	return null !== $full && (float) $full > (float) $net ? $full : $net;
}

/** Sconto = netto del cliente, solo quando è più basso del listino pieno. */
function atl_filter_sale( $price, $product ) {
	if ( ! atl_active() ) {
		return $price;
	}
	$net = atl_price( $product, atl_user_listino() );
	if ( null === $net ) {
		return $price;
	}
	return (float) atl_filter_regular( $price, $product ) > (float) $net ? $net : '';
}

foreach ( array( 'woocommerce_product_get_', 'woocommerce_product_variation_get_' ) as $atl_prefix ) {
	add_filter( $atl_prefix . 'price', 'atl_filter_price', 99, 2 );
	add_filter( $atl_prefix . 'regular_price', 'atl_filter_regular', 99, 2 );
	add_filter( $atl_prefix . 'sale_price', 'atl_filter_sale', 99, 2 );
}
add_filter( 'woocommerce_variation_prices_price', 'atl_filter_price', 99, 2 );
add_filter( 'woocommerce_variation_prices_regular_price', 'atl_filter_regular', 99, 2 );
add_filter( 'woocommerce_variation_prices_sale_price', 'atl_filter_sale', 99, 2 );
add_filter(
	'woocommerce_get_variation_prices_hash',
	function ( $hash ) {
		$hash[] = atl_active() ? atl_user_listino() . '-' . get_option( ATL_FULL_OPTION, 0 ) : 0;
		return $hash;
	}
);

// Il netto dedicato non è una promozione: niente etichetta "In offerta".
add_filter(
	'woocommerce_sale_flash',
	function ( $html ) {
		return atl_active() ? '' : $html;
	},
	99
);

add_action(
	'wp_head',
	function () {
		if ( atl_active() ) {
			echo '<style>.price del,.price del .amount,.wc-block-components-product-price del{color:#c00!important;opacity:1}.price ins{text-decoration:none;font-weight:700}</style>';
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

/* Quale listino è il "pieno" da barrare: WooCommerce > Impostazioni > Prodotti. */
add_filter(
	'woocommerce_products_general_settings',
	function ( $settings ) {
		$choices = array( 0 => 'Nessuno (niente prezzo barrato)' );
		for ( $i = 1; $i <= 9; $i++ ) {
			$choices[ $i ] = 'Listino ' . $i;
		}
		$settings[] = array(
			'type'  => 'title',
			'id'    => 'atl_section',
			'title' => 'Listini per cliente',
		);
		$settings[] = array(
			'type'    => 'select',
			'id'      => ATL_FULL_OPTION,
			'title'   => 'Listino pieno da barrare',
			'options' => $choices,
			'default' => 0,
		);
		$settings[] = array(
			'type' => 'sectionend',
			'id'   => 'atl_section',
		);
		return $settings;
	}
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
