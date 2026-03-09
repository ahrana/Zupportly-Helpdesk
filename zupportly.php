<?php
/**
 * Plugin Name:       Zupportly
 * Plugin URI:        https://cxrana.wordpress.com/2026/01/07/zupportly/
 * Description:       Complete Helpdesk & Ticketing solution for WordPress, featuring department-based routing, Unique Tracking, Email alerts, and a secure Front-end Portal.
 * Version:           1.0
 * Requires at least: 6.0
 * Requires PHP:      7.0
 * Author:            Anowar Hossain Rana
 * Author URI:        https://cxrana.wordpress.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zupportly
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
define( 'ZUPPORTLY_VERSION', '1.0' );
define( 'ZUPPORTLY_PATH', plugin_dir_path( __FILE__ ) );
define( 'ZUPPORTLY_URL', plugin_dir_url( __FILE__ ) );

// Load agent role helpers FIRST (used by admin.php).
require_once ZUPPORTLY_PATH . 'includes/agent-roles.php';

// Include settings and logic files.
require_once ZUPPORTLY_PATH . 'includes/settings.php';
require_once ZUPPORTLY_PATH . 'includes/admin.php';
require_once ZUPPORTLY_PATH . 'includes/frontend.php';

// Register custom post type.
function zupportly_register_cpt() {
	$labels = array(
		'name'          => __( 'Zupportly', 'zupportly' ),
		'singular_name' => __( 'Ticket', 'zupportly' ),
		'menu_name'     => __( 'Zupportly', 'zupportly' ),
		'edit_item'     => __( 'View Ticket', 'zupportly' ),
		'all_items'     => __( 'All Tickets', 'zupportly' ),
	);

	$args = array(
		'labels'          => $labels,
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => true,
		'supports'        => array(),
		'hierarchical'    => false,
		'menu_icon'       => 'dashicons-tickets-alt',
		'capability_type' => 'post',
		'capabilities'    => array(
			'create_posts' => false,
		),
		'map_meta_cap'    => true,
	);

	register_post_type( 'zupportly_ticket', $args );
}
add_action( 'init', 'zupportly_register_cpt' );
