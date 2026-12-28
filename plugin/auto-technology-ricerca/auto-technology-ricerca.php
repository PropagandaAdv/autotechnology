<?php
/**
 * Plugin Name: Auto Technology - Ricerca prodotti
 * Description: La ricerca del sito cerca tra i prodotti e il template "Archivio prodotti" mostra il numero reale dei risultati.
 * Version: 1.0.0
 * Author: Propaganda Adv
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

/** Titolo "prodotti trovati" nel template Elementor "Archivio prodotti". */
const ATR_COUNT_WIDGET = 'a400034';

/**
 * La barra di ricerca invia solo ?s=: senza post_type WordPress usa la pagina
 * di ricerca generica, che non mostra i prodotti.
 */
add_filter(
	'request',
	function ( $vars ) {
		if ( ! is_admin() && isset( $vars['s'] ) && empty( $vars['post_type'] ) ) {
			$vars['post_type'] = 'product';
		}
		return $vars;
	}
);

/** Nella ricerca il contatore riporta i risultati, non tutto il catalogo. */
add_filter(
	'elementor/widget/render_content',
	function ( $content, $widget ) {
		if ( ATR_COUNT_WIDGET !== $widget->get_id() || ! is_search() ) {
			return $content;
		}
		$found = (int) $GLOBALS['wp_the_query']->found_posts;
		$label = 1 === $found ? '1 prodotto trovato' : $found . ' prodotti trovati';
		return preg_replace( '/\d+\s+prodotti trovati/', $label, $content );
	},
	10,
	2
);
