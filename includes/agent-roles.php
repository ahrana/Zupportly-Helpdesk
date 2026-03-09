<?php
/**
 * Agent Role & Permission Utilities for Zupportly
 * - Custom role "ticket_agent" controls access.
 * - Admins (manage_options) always have full access to everything.
 * - Unassigned tickets visible to ALL agents (and admin).
 * - Any agent can reply to an unassigned ticket; doing so auto-assigns it to them.
 * - Any agent (or admin) can transfer ownership of any ticket.
 * - Settings page is admin-only.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------
   1. Register / remove the "Ticket Agent" WP role
------------------------------------------------------------------ */
function zupportly_register_agent_role() {
	add_role( 'ticket_agent', __( 'Ticket Agent', 'zupportly' ),
		array( 'read' => true, 'zupportly_agent' => true ) );
}
add_action( 'init', 'zupportly_register_agent_role' );

function zupportly_remove_agent_role() { remove_role( 'ticket_agent' ); }
register_deactivation_hook( ZUPPORTLY_PATH . 'zupportly.php', 'zupportly_remove_agent_role' );

/* ------------------------------------------------------------------
   2. Grant CPT capabilities to ticket_agent users so WP admin works
------------------------------------------------------------------ */
add_filter( 'user_has_cap', 'zupportly_grant_cpt_caps', 10, 4 );
function zupportly_grant_cpt_caps( $allcaps, $caps, $args, $user ) {
	if ( empty( $allcaps['zupportly_agent'] ) ) return $allcaps;
	$allcaps['read']                 = true;
	$allcaps['edit_posts']           = true;
	$allcaps['edit_others_posts']    = true;
	$allcaps['edit_published_posts'] = true;
	$allcaps['read_private_posts']   = true;
	return $allcaps;
}

/* ------------------------------------------------------------------
   3. Helpers
------------------------------------------------------------------ */
function zupportly_get_agents() {
	return (array) get_option( 'zupportly_agents', array() );
}

/** True if current user is admin OR has ticket_agent role. */
function zupportly_current_user_is_agent() {
	return current_user_can( 'manage_options' ) || current_user_can( 'zupportly_agent' );
}

/** Get all WP users with ticket_agent role. */
function zupportly_get_agent_wp_users() {
	return get_users( array(
		'role'    => 'ticket_agent',
		'orderby' => 'display_name',
		'order'   => 'ASC',
		'fields'  => array( 'ID', 'display_name', 'user_email' ),
	) );
}

/**
 * Can current user reply to a ticket?
 * - Admin: always yes.
 * - ticket_agent:
 *     • Unassigned ticket → yes (and will auto-assign on reply).
 *     • Assigned to this agent → yes.
 *     • Assigned to another agent → no.
 */
function zupportly_current_user_can_reply( $ticket_id ) {
	if ( current_user_can( 'manage_options' ) ) return true;
	if ( ! current_user_can( 'zupportly_agent' ) ) return false;
	$assigned_uid = absint( get_post_meta( $ticket_id, '_zupportly_assigned_user_id', true ) );
	if ( ! $assigned_uid ) return true; // Unassigned — any agent may reply.
	return get_current_user_id() === $assigned_uid;
}

/* ------------------------------------------------------------------
   4. Ticket list: show unassigned + own tickets to agents;
      admins see everything.
------------------------------------------------------------------ */
function zupportly_filter_tickets_for_agent( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() ) return;
	if ( 'zupportly_ticket' !== $query->get( 'post_type' ) ) return;
	if ( current_user_can( 'manage_options' ) ) return;
	if ( ! current_user_can( 'zupportly_agent' ) ) return;

	// Show tickets assigned to this agent OR unassigned (no _zupportly_assigned_user_id).
	$uid      = get_current_user_id();
	$existing = (array) $query->get( 'meta_query' );
	$existing[] = array(
		'relation' => 'OR',
		array( 'key' => '_zupportly_assigned_user_id', 'value' => $uid, 'compare' => '=', 'type' => 'NUMERIC' ),
		array( 'key' => '_zupportly_assigned_user_id', 'compare' => 'NOT EXISTS' ),
		array( 'key' => '_zupportly_assigned_user_id', 'value' => '', 'compare' => '=' ),
		array( 'key' => '_zupportly_assigned_user_id', 'value' => '0', 'compare' => '=' ),
	);
	$existing['relation'] = 'AND';
	$query->set( 'meta_query', $existing );
}
add_action( 'pre_get_posts', 'zupportly_filter_tickets_for_agent' );

/* ------------------------------------------------------------------
   5. Guard: block non-admin, non-agent users from ticket screens
------------------------------------------------------------------ */
function zupportly_guard_ticket_screen() {
	$screen = get_current_screen();
	if ( ! $screen || 'zupportly_ticket' !== $screen->post_type ) return;
	if ( current_user_can( 'manage_options' ) || current_user_can( 'zupportly_agent' ) ) return;
	wp_die( esc_html__( 'You do not have permission to access Zupportly tickets.', 'zupportly' ) );
}
add_action( 'current_screen', 'zupportly_guard_ticket_screen' );

/* ------------------------------------------------------------------
   6. Guard: Settings page admin-only
------------------------------------------------------------------ */
function zupportly_guard_settings_page() {
	if ( ! isset( $_GET['page'] ) || 'zupportly' !== $_GET['page'] ) return;
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Only administrators can access Zupportly Settings.', 'zupportly' ) );
	}
}
add_action( 'admin_init', 'zupportly_guard_settings_page' );

/* ------------------------------------------------------------------
   7. After login redirect ticket_agent → Zupportly Dashboard
      Admins go to their normal WP dashboard.
------------------------------------------------------------------ */
function zupportly_agent_login_redirect( $redirect_to, $request, $user ) {
	if ( is_wp_error( $user ) || ! $user ) return $redirect_to;
	// Only redirect pure ticket_agents (not admins who also have the role).
	if ( in_array( 'ticket_agent', (array) $user->roles, true )
		&& ! in_array( 'administrator', (array) $user->roles, true ) ) {
		return admin_url( 'admin.php?page=zupportly-dashboard' );
	}
	return $redirect_to;
}
add_filter( 'login_redirect', 'zupportly_agent_login_redirect', 10, 3 );

/* ------------------------------------------------------------------
   8. Hide irrelevant WP menu items for ticket_agent (not for admin)
------------------------------------------------------------------ */
function zupportly_clean_agent_menu() {
	if ( current_user_can( 'manage_options' ) ) return; // Admins see everything.
	if ( ! current_user_can( 'zupportly_agent' ) ) return;
	remove_menu_page( 'index.php' );
	remove_menu_page( 'edit.php' );
	remove_menu_page( 'upload.php' );
	remove_menu_page( 'edit.php?post_type=page' );
	remove_menu_page( 'edit-comments.php' );
	remove_menu_page( 'themes.php' );
	remove_menu_page( 'plugins.php' );
	remove_menu_page( 'users.php' );
	remove_menu_page( 'tools.php' );
	remove_menu_page( 'options-general.php' );
	remove_submenu_page( 'edit.php?post_type=zupportly_ticket', 'zupportly' );
}
add_action( 'admin_menu', 'zupportly_clean_agent_menu', 999 );

/* ------------------------------------------------------------------
   9. Avatar helpers
------------------------------------------------------------------ */
/** Get avatar URL for an agent WP user ID (stored in user meta). */
function zupportly_get_agent_avatar_url( $user_id ) {
	return (string) get_user_meta( $user_id, '_zupportly_avatar_url', true );
}

/** Render a small avatar circle (img or initials fallback). */
function zupportly_agent_avatar_html( $user_id, $display_name, $size = 28 ) {
	$url = zupportly_get_agent_avatar_url( $user_id );
	if ( $url ) {
		return '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $display_name ) . '" '
			. 'class="zupportly-agent-avatar-img" width="' . esc_attr( $size ) . '" height="' . esc_attr( $size ) . '" '
			. 'title="' . esc_attr( $display_name ) . '" '
			. 'style="width:' . esc_attr( $size ) . 'px;height:' . esc_attr( $size ) . 'px;border-radius:50%;object-fit:cover;border:2px solid #e0e8f5;">';
	}
	$initials = strtoupper( mb_substr( $display_name, 0, 1 ) );
	return '<span class="zupportly-agent-avatar" title="' . esc_attr( $display_name ) . '" '
		. 'style="width:' . esc_attr( $size ) . 'px;height:' . esc_attr( $size ) . 'px;font-size:' . round( $size * 0.45 ) . 'px;">'
		. esc_html( $initials ) . '</span>';
}
