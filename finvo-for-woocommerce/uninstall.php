<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$finvo_wc_settings = get_option( 'finvo_wc_settings', array() );

if ( is_array( $finvo_wc_settings ) && isset( $finvo_wc_settings['remove_data_on_uninstall'] ) && 'yes' === $finvo_wc_settings['remove_data_on_uninstall'] ) {
	delete_option( 'finvo_wc_settings' );
	delete_option( 'finvo_wc_dictionaries' );
}
