<?php
/**
 * Plugin Name: Auto Technology - Marche automatiche
 * Description: Assegna la marca ai prodotti il cui nome contiene il nome della marca, per quelli gia presenti e per quelli importati da Danea.
 * Version: 1.0.0
 * Author: Propaganda Adv
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

/** slug della marca => parole cercate nel nome del prodotto (parole intere). */
function atm_brands() {
	return array(
		'altimani-lift'     => array( 'altimani' ),
		'anteo'             => array( 'anteo' ),
		'bar'               => array( 'bar', 'bär' ),
		'caroil'            => array( 'caroil' ),
		'dautel'            => array( 'dautel' ),
		'dhollandia'        => array( 'dhollandia' ),
		'elefantcar'        => array( 'elefantcar' ),
		'far'               => array( 'far' ),
		'mbb-palfinger'     => array( 'mbb' ),
		'mir-sponde'        => array( 'mir' ),
		'palfinger-palgate' => array( 'palfinger', 'palgate' ),
		'sorensen'          => array( 'sorensen', 'sörensen' ),
		'zepro'             => array( 'zepro' ),
	);
}

function atm_match( $title ) {
	$slugs = array();
	foreach ( atm_brands() as $slug => $words ) {
		// "5bar" (unita di misura) non deve contare come marca BAR: serve un confine prima e dopo.
		$pattern = '/(?<![\p{L}\p{N}])(' . implode( '|', array_map( 'preg_quote', $words ) ) . ')(?![\p{L}\p{N}])/iu';
		if ( preg_match( $pattern, html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) ) ) {
			$slugs[] = $slug;
		}
	}
	return $slugs;
}

/** Aggiunge le marche trovate senza togliere quelle gia assegnate. Non crea marche nuove. */
function atm_assign( $post_id, $title ) {
	$ids = array();
	foreach ( atm_match( $title ) as $slug ) {
		$term = get_term_by( 'slug', $slug, 'product_brand' );
		if ( $term ) {
			$ids[] = (int) $term->term_id;
		}
	}
	if ( $ids ) {
		wp_set_object_terms( $post_id, $ids, 'product_brand', true );
	}
	return (bool) $ids;
}

add_action(
	'save_post_product',
	function ( $post_id, $post ) {
		if ( ! wp_is_post_revision( $post_id ) && 'auto-draft' !== $post->post_status ) {
			atm_assign( $post_id, $post->post_title );
		}
	},
	50,
	2
);

/* WooCommerce riscrive le marche dopo il salvataggio del post: si riassegnano a salvataggio finito. */
function atm_after_product_save( $product_id ) {
	atm_assign( $product_id, get_post_field( 'post_title', $product_id ) );
}
add_action( 'woocommerce_new_product', 'atm_after_product_save', 50 );
add_action( 'woocommerce_update_product', 'atm_after_product_save', 50 );

/* Primo passaggio su tutto il catalogo, a blocchi, al primo caricamento della bacheca. */
register_activation_hook(
	__FILE__,
	function () {
		update_option( 'atm_cursor', 0, false );
	}
);

add_action(
	'admin_init',
	function () {
		global $wpdb;
		$cursor = get_option( 'atm_cursor' );
		if ( false === $cursor || 'done' === $cursor || ! taxonomy_exists( 'product_brand' ) ) {
			return;
		}
		$start = time();
		do {
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status <> 'trash' AND ID > %d ORDER BY ID LIMIT 200", (int) $cursor )
			);
			foreach ( $rows as $row ) {
				atm_assign( (int) $row->ID, $row->post_title );
				$cursor = (int) $row->ID;
			}
			update_option( 'atm_cursor', $rows ? $cursor : 'done', false );
		} while ( $rows && time() - $start < 15 );
	}
);

add_action(
	'admin_notices',
	function () {
		$cursor = get_option( 'atm_cursor' );
		if ( current_user_can( 'manage_woocommerce' ) && false !== $cursor && 'done' !== $cursor ) {
			echo '<div class="notice notice-info"><p>Marche: assegnazione in corso. Ricarica questa pagina finch&eacute; l\'avviso scompare.</p></div>';
		}
	}
);
