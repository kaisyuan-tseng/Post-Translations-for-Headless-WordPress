<?php
/**
 * Post Translations — uninstall cleanup.
 *
 * Runs only when the plugin is deleted through wp-admin (not on deactivation).
 * The plugin stores everything as post meta, so deleting it removes all
 * translation content. Nothing is stored in options or custom tables.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

/*
 * Translation meta keys all share the `posttrans_` prefix:
 *   posttrans_base_lang, posttrans_<code>_<field>, posttrans_<code>_featured_image.
 * A direct, prepared DELETE is the reliable way to clear variable-suffix keys.
 */
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( 'posttrans_' ) . '%'
	)
);

/*
 * 2.0.0 was a hard prefix cutover with no data migration. If this install still
 * carries pre-2.0 legacy data, remove it here so a clean reinstall starts empty.
 */
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( 'pt_' ) . '%'
	)
);

/*
 * Transients created by third-party tooling that cached our REST output are not
 * ours to own; core transient garbage collection handles expiry.
 */
