<?php
// Solo alla cancellazione del plugin: le righe già presenti sugli ordini restano.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'atc_settings' );
