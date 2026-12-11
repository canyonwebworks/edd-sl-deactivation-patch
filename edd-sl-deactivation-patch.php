<?php
/**
 * Plugin Name: Deactivation Patch for Easy Digital Downloads Software License
 * Description: Intercepts "Deactivate Site" links on the front end and processes them via a REST endpoint instead of EDD's init-based edd_action dispatcher, which fails, maybe when page caching prevents the request from reaching PHP.
 * Version: 1.0.0
 * Author: Canyon Webworks
 * Author URI: https://canyonwebworks.com
 *
 * Deactivation Patch
 * Copyright: (c) 2022-2026 Canyon Webworks
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * License: GNU General Public License v3.0
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue our JS on the Order History page
 *
 * @return void
 */
function deactivation_patch_enqueue_scripts(): void {

	global $post;

	if ( isset( $post->ID ) && intval( edd_get_option( 'purchase_history_page' ) ) === $post->ID ) {
		wp_enqueue_script( 'sl-deactivation', 'assets/deactivation-patch.js', [ 'wp-dom-ready' ], '1.0.0', true );
		wp_localize_script( 'sl-deactivation', 'slVars', [
			'url' => esc_url_raw( rest_url( 'v1/edd/sl/deactivation/patch' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' )
		] );
	}

}
add_action( 'wp_enqueue_scripts', 'deactivation_patch_enqueue_scripts', 11 );

/**
 * Adds a status <div> the two places on the licenses-manage-single.php template
 * in order to provide deactivation feedback
 *
 * Styled for Bootstrap but filterable with hook `edd_sl_deactivation_patch_div`
 *
 * @param int $license_id
 *
 * @return void
 */
function deactivation_patch_edd_sl_license_sites_row_end( $license_id ): void {

	$html = apply_filters( 'edd_sl_deactivation_patch_div', '<div class="my-3 p-4 alert" id="deactivation-status-msg" role="alert" aria-live="polite" style="display:none;"></div>', $license_id );

	echo wp_kses( $html, [
		'div' => [
			'class'     => [],
			'id'        => [],
			'style'     => [],
			'role'      => [],
			'aria-live' => [],
		],
	] );
}
add_action( 'edd_sl_license_sites_row_end', 'deactivation_patch_edd_sl_license_sites_row_end' );


/**
 * Register a REST API deactivation endpoint
 *
 * @return void
 */
add_action( 'rest_api_init', function(): void {

	register_rest_route( 'v1/edd/sl/deactivation', '/patch', [
		'methods'             => 'POST',
		'callback'            => 'deactivation_patch_rest_worker',
		 // User must be logged in to proceed, which offers the first layer of security
		'permission_callback' => function () {
			return is_user_logged_in();
		},
		'args'                => [
			'license_id' => [
				'required'          => true,
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			],
			'site_id' => [
				'required'          => true,
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
			],
		],
	] );

} );

/**
 * Rest SL deactivation function, hit by logged-in users only
 *
 * Still allows admin-level user to deactivate someone else's license
 * if they happen to be on that user's frontend account pages
 *
 * @param WP_Rest_Request $request
 *
 * @return WP_Error|WP_REST_Response
 */
function deactivation_patch_rest_worker( WP_REST_Request $request ) {

	$license_id = $request->get_param( 'license_id' );
	$license    = edd_software_licensing()->get_license( $license_id );

	if ( false === $license || $license_id !== $license->ID ) {
		return new WP_Error(
			'invalid_license',
			__( 'Invalid license specified.', 'edd_sl' ),
			[ 'status' => 404 ]
		);
	}

	if ( ! current_user_can( 'manage_licenses' ) && get_current_user_id() !== (int) $license->user_id ) {
		return new WP_Error(
			'forbidden',
			__( 'You are not allowed to manage this license.', 'edd_sl' ),
			[ 'status' => 403 ]
		);
	}

	$site_id  = $request->get_param( 'site_id' );

	if ( empty( $site_id ) ) {
		return new WP_Error(
			'invalid_site',
			__( 'No site specified for deactivation.', 'edd_sl' ),
			[ 'status' => 400 ]
		);
	}

	$removed = $license->remove_site( $site_id );

	if ( ! $removed ) {
		return new WP_Error(
			'remove_site_failed',
			__( 'That site could not be deactivated. It may already be removed or belong to a different license.', 'edd_sl' ),
			[ 'status' => 400 ]
		);
	}

	return rest_ensure_response( [
		'success' => true,
		'message' => __( 'Site deactivated successfully.', 'edd_sl' ),
	] );

}