<?php
/**
 * Editorial and shop roles.
 *
 * @package Borgodasso
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page capabilities WooCommerce grants to Shop manager.
 *
 * @return string[]
 */
function borgodasso_shop_manager_page_caps(): array {
	return array(
		'read_private_pages',
		'edit_pages',
		'edit_published_pages',
		'edit_private_pages',
		'edit_others_pages',
		'publish_pages',
		'delete_pages',
		'delete_private_pages',
		'delete_published_pages',
		'delete_others_pages',
	);
}

/**
 * Keep Shop manager on the shop: website pages stay with Web editor and Administrator.
 *
 * WooCommerce restores these capabilities when roles are recreated, so the restriction
 * is reapplied on init only when a page capability is present.
 */
function borgodasso_restrict_shop_manager_pages(): void {
	$role = get_role( 'shop_manager' );

	if ( ! $role instanceof WP_Role ) {
		return;
	}

	foreach ( borgodasso_shop_manager_page_caps() as $cap ) {
		if ( $role->has_cap( $cap ) ) {
			$role->remove_cap( $cap );
		}
	}
}
add_action( 'init', 'borgodasso_restrict_shop_manager_pages', 20 );

/**
 * Show the content role as Web editor in Users screens.
 */
function borgodasso_rename_editor_to_web_editor(): void {
	global $wp_roles;

	if ( ! $wp_roles instanceof WP_Roles || ! isset( $wp_roles->roles['editor'] ) ) {
		return;
	}

	if ( 'Web editor' === $wp_roles->roles['editor']['name'] ) {
		return;
	}

	$wp_roles->roles['editor']['name'] = 'Web editor';
	$wp_roles->role_names['editor']    = 'Web editor';

	if ( isset( $wp_roles->role_objects['editor'] ) ) {
		$wp_roles->role_objects['editor']->name = 'Web editor';
	}

	update_option( $wp_roles->role_key, $wp_roles->roles );
}
add_action( 'init', 'borgodasso_rename_editor_to_web_editor', 20 );
