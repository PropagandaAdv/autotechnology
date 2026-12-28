<?php
/**
 * Plugin Name: Auto Technology - Descrizione prodotto
 * Description: Mostra nella scheda "Descrizione" il testo salvato sul prodotto, anche se un altro filtro del sito svuota the_content. Nasconde la scheda se non c'e testo.
 * Version: 1.0.0
 * Author: Propaganda Adv
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

/** Testo salvato sul prodotto, senza passare dai filtri. Vuoto se manca o e la sola "O" lasciata dall'importazione. */
function atd_description( $product_id ) {
	$text  = trim( (string) get_post_field( 'post_content', $product_id, 'raw' ) );
	$plain = trim( wp_strip_all_tags( $text ) );

	return ( '' === $plain || 'O' === $plain ) ? '' : $text;
}

function atd_tabs( $tabs ) {
	$id = get_queried_object_id();
	if ( ! $id || 'product' !== get_post_type( $id ) || post_password_required( $id ) ) {
		return $tabs;
	}

	if ( '' === atd_description( $id ) ) {
		unset( $tabs['description'] );
		return $tabs;
	}

	$tabs['description'] = array(
		'title'    => __( 'Description', 'woocommerce' ),
		'priority' => 10,
		'callback' => 'atd_render',
	);

	return $tabs;
}
add_filter( 'woocommerce_product_tabs', 'atd_tabs', 999 );

function atd_render() {
	echo '<h2>' . esc_html__( 'Description', 'woocommerce' ) . '</h2>';
	echo wpautop( wp_kses_post( atd_description( get_queried_object_id() ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
