<?php
/**
 * Schermata WooCommerce > Contrassegno.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_submenu_page(
			'woocommerce',
			__( 'Supplemento contrassegno', 'auto-technology-contrassegno' ),
			__( 'Contrassegno', 'auto-technology-contrassegno' ),
			'manage_woocommerce',
			'atc-contrassegno',
			'atc_settings_page'
		);
	},
	99
);

/** Tutte le spedizioni di tutte le zone: "metodo:istanza" => etichetta. */
function atc_all_methods() {
	$zones   = WC_Shipping_Zones::get_zones();
	$zones[] = array( 'zone_id' => 0 );
	$list    = array();
	foreach ( $zones as $data ) {
		$zone = new WC_Shipping_Zone( $data['zone_id'] );
		foreach ( $zone->get_shipping_methods() as $method ) {
			$label = $zone->get_zone_name() . ': ' . $method->get_title() . ' (' . $method->id . ':' . $method->get_instance_id() . ')';
			if ( ! $method->is_enabled() ) {
				$label .= ' - ' . __( 'disattivata', 'auto-technology-contrassegno' );
			}
			$list[ $method->id . ':' . $method->get_instance_id() ] = $label;
		}
	}
	return $list;
}

/** Importo non negativo, stringa vuota se non impostato. Accetta la virgola. */
function atc_clean_number( $value ) {
	$value = is_string( $value ) ? trim( sanitize_text_field( $value ) ) : '';
	if ( '' === $value ) {
		return '';
	}
	$number = wc_format_decimal( $value );
	return is_numeric( $number ) && $number >= 0 ? (string) $number : '';
}

add_action(
	'admin_post_atc_save',
	function () {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Non hai i permessi per questa operazione.', 'auto-technology-contrassegno' ), 403 );
		}
		check_admin_referer( 'atc_save' );

		$in  = isset( $_POST['atc'] ) ? (array) wp_unslash( $_POST['atc'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$out = atc_defaults();

		$out['enabled'] = empty( $in['enabled'] ) ? 'no' : 'yes';
		$out['taxable'] = empty( $in['taxable'] ) ? 'no' : 'yes';
		$out['label']   = isset( $in['label'] ) ? trim( str_replace( array( '<', '>' ), '', sanitize_text_field( $in['label'] ) ) ) : '';
		$out['type']    = isset( $in['type'] ) && in_array( $in['type'], array( 'fixed', 'percent', 'both' ), true ) ? $in['type'] : 'fixed';
		$out['base']    = isset( $in['base'] ) && 'products_shipping' === $in['base'] ? 'products_shipping' : 'products';
		foreach ( array( 'fixed', 'percent', 'min', 'max', 'free_over', 'max_order' ) as $key ) {
			$out[ $key ] = atc_clean_number( $in[ $key ] ?? '' );
		}
		$class            = isset( $in['tax_class'] ) ? sanitize_title( $in['tax_class'] ) : '';
		$out['tax_class'] = in_array( $class, WC_Tax::get_tax_class_slugs(), true ) ? $class : '';

		foreach ( array_keys( atc_all_methods() ) as $rate_id ) {
			$out['methods'][ $rate_id ] = array(
				'cod' => empty( $in['methods'][ $rate_id ]['cod'] ) ? 'no' : 'yes',
				'fee' => empty( $in['methods'][ $rate_id ]['fee'] ) ? 'no' : 'yes',
			);
		}

		update_option( ATC_OPTION, $out );
		wp_safe_redirect( admin_url( 'admin.php?page=atc-contrassegno&salvato=1' ) );
		exit;
	}
);

function atc_number_row( $s, $key, $label, $help = '' ) {
	printf(
		'<tr><th><label for="atc_%1$s">%2$s</label></th><td><input type="text" inputmode="decimal" class="small-text" id="atc_%1$s" name="atc[%1$s]" value="%3$s">%4$s</td></tr>',
		esc_attr( $key ),
		esc_html( $label ),
		esc_attr( str_replace( '.', wc_get_price_decimal_separator(), $s[ $key ] ) ),
		$help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
	);
}

function atc_settings_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$s    = atc_settings();
	$d    = 'auto-technology-contrassegno';
	$set  = 'percent' !== $s['type'] ? (float) $s['fixed'] : 0;
	$set += 'fixed' !== $s['type'] ? (float) $s['percent'] : 0;
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Supplemento contrassegno', 'auto-technology-contrassegno' ); ?></h1>
		<?php if ( isset( $_GET['salvato'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success"><p><?php esc_html_e( 'Impostazioni salvate.', 'auto-technology-contrassegno' ); ?></p></div>
		<?php endif; ?>
		<?php if ( 'yes' !== $s['enabled'] || $set <= 0 ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'Il supplemento ora è disattivato: serve la casella "Attiva" e un importo maggiore di zero.', 'auto-technology-contrassegno' ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="atc_save">
			<?php wp_nonce_field( 'atc_save' ); ?>
			<table class="form-table">
				<tr><th><?php esc_html_e( 'Attiva supplemento', 'auto-technology-contrassegno' ); ?></th>
					<td><label><input type="checkbox" name="atc[enabled]" value="1" <?php checked( $s['enabled'], 'yes' ); ?>> <?php esc_html_e( 'Attiva', 'auto-technology-contrassegno' ); ?></label></td></tr>
				<tr><th><label for="atc_label"><?php esc_html_e( 'Etichetta', 'auto-technology-contrassegno' ); ?></label></th>
					<td><input type="text" class="regular-text" id="atc_label" name="atc[label]" value="<?php echo esc_attr( $s['label'] ); ?>"></td></tr>
				<tr><th><label for="atc_type"><?php esc_html_e( 'Tipo', 'auto-technology-contrassegno' ); ?></label></th>
					<td><select id="atc_type" name="atc[type]">
						<option value="fixed" <?php selected( $s['type'], 'fixed' ); ?>><?php esc_html_e( 'Importo fisso', 'auto-technology-contrassegno' ); ?></option>
						<option value="percent" <?php selected( $s['type'], 'percent' ); ?>><?php esc_html_e( 'Percentuale', 'auto-technology-contrassegno' ); ?></option>
						<option value="both" <?php selected( $s['type'], 'both' ); ?>><?php esc_html_e( 'Fisso + percentuale', 'auto-technology-contrassegno' ); ?></option>
					</select></td></tr>
				<?php
				atc_number_row( $s, 'fixed', __( 'Importo fisso (€)', 'auto-technology-contrassegno' ) );
				atc_number_row( $s, 'percent', __( 'Percentuale (%)', 'auto-technology-contrassegno' ) );
				?>
				<tr><th><label for="atc_base"><?php esc_html_e( 'Base della percentuale', 'auto-technology-contrassegno' ); ?></label></th>
					<td><select id="atc_base" name="atc[base]">
						<option value="products" <?php selected( $s['base'], 'products' ); ?>><?php esc_html_e( 'Solo prodotti', 'auto-technology-contrassegno' ); ?></option>
						<option value="products_shipping" <?php selected( $s['base'], 'products_shipping' ); ?>><?php esc_html_e( 'Prodotti + spedizione', 'auto-technology-contrassegno' ); ?></option>
					</select></td></tr>
				<?php
				atc_number_row( $s, 'min', __( 'Supplemento minimo (€)', 'auto-technology-contrassegno' ) );
				atc_number_row( $s, 'max', __( 'Supplemento massimo (€)', 'auto-technology-contrassegno' ) );
				atc_number_row( $s, 'free_over', __( 'Gratuito oltre (€)', 'auto-technology-contrassegno' ), __( 'Calcolato sui prodotti, dopo gli sconti. Vuoto: mai gratuito.', 'auto-technology-contrassegno' ) );
				atc_number_row( $s, 'max_order', __( 'Contrassegno disponibile fino a (€)', 'auto-technology-contrassegno' ), __( 'Totale di prodotti e spedizione, senza supplemento. Vuoto: nessun limite.', 'auto-technology-contrassegno' ) );
				?>
				<tr><th><?php esc_html_e( 'Imposte', 'auto-technology-contrassegno' ); ?></th>
					<td><label><input type="checkbox" name="atc[taxable]" value="1" <?php checked( $s['taxable'], 'yes' ); ?>> <?php esc_html_e( 'Supplemento imponibile', 'auto-technology-contrassegno' ); ?></label>
						<p><select name="atc[tax_class]">
							<option value=""><?php esc_html_e( 'Aliquota standard', 'auto-technology-contrassegno' ); ?></option>
							<?php foreach ( WC_Tax::get_tax_classes() as $name ) : ?>
								<option value="<?php echo esc_attr( sanitize_title( $name ) ); ?>" <?php selected( $s['tax_class'], sanitize_title( $name ) ); ?>><?php echo esc_html( $name ); ?></option>
							<?php endforeach; ?>
						</select></p>
						<p class="description"><?php esc_html_e( 'Ha effetto solo se le imposte di WooCommerce sono attive.', 'auto-technology-contrassegno' ); ?></p></td></tr>
			</table>
			<h2><?php esc_html_e( 'Spedizioni', 'auto-technology-contrassegno' ); ?></h2>
			<table class="widefat striped" style="max-width:900px">
				<thead><tr>
					<th><?php esc_html_e( 'Spedizione', 'auto-technology-contrassegno' ); ?></th>
					<th><?php esc_html_e( 'Contrassegno disponibile', 'auto-technology-contrassegno' ); ?></th>
					<th><?php esc_html_e( 'Applica supplemento', 'auto-technology-contrassegno' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( atc_all_methods() as $rate_id => $label ) : ?>
					<tr>
						<td><?php echo esc_html( $label ); ?></td>
						<?php foreach ( array( 'cod', 'fee' ) as $key ) : ?>
							<td><input type="checkbox" aria-label="<?php echo esc_attr( $label ); ?>" name="atc[methods][<?php echo esc_attr( $rate_id ); ?>][<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( atc_method_rule( $rate_id, $key ) ); ?>></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php submit_button( __( 'Salva', 'auto-technology-contrassegno' ) ); ?>
		</form>
	</div>
	<?php
}
