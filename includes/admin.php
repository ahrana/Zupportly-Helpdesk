<?php
/**
 * Admin Logic for Zupportly — v4
 *
 * Changes:
 *  - Admin can access Dashboard + Create Ticket.
 *  - Unassigned tickets visible to any agent; replying auto-assigns.
 *  - Any agent/admin can transfer ticket ownership.
 *  - Assignment meta box uses WP User IDs.
 *  - Redesigned ticket list columns + view ticket screen.
 *  - Agent avatar support in assignment meta box.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------
   Asset Enqueue
------------------------------------------------------------------ */
function zupportly_enqueue_admin_assets( $hook ) {
	$screen = get_current_screen();
	if ( ! $screen ) return;
	if ( 'zupportly_ticket' === $screen->post_type || strpos( $hook, 'zupportly' ) !== false ) {
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_media(); // needed for avatar upload in settings
		wp_enqueue_script( 'jquery-ui-sortable' );
		wp_enqueue_script( 'zupportly-admin', ZUPPORTLY_URL . 'assets/js/et-admin.js',
			array( 'jquery', 'jquery-ui-sortable' ), ZUPPORTLY_VERSION, true );
		wp_localize_script( 'zupportly-admin', 'zupportly_admin_ajax', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'zupportly_admin_nonce' ),
		) );
		wp_enqueue_style( 'zupportly-admin-style', ZUPPORTLY_URL . 'assets/css/et-admin-style.css',
			array(), ZUPPORTLY_VERSION );
	}
}
add_action( 'admin_enqueue_scripts', 'zupportly_enqueue_admin_assets' );

function zupportly_enable_multipart_form_data() {
	global $post;
	if ( isset( $post->post_type ) && 'zupportly_ticket' === $post->post_type ) {
		echo ' enctype="multipart/form-data"';
	}
}
add_action( 'post_edit_form_tag', 'zupportly_enable_multipart_form_data' );

/* ------------------------------------------------------------------
   Admin Init
------------------------------------------------------------------ */
add_action( 'admin_init', function () {
	remove_post_type_support( 'zupportly_ticket', 'title' );
	remove_post_type_support( 'zupportly_ticket', 'editor' );
	register_setting( 'zupportly_settings', 'zupportly_agents',    'zupportly_sanitize_agents' );
	register_setting( 'zupportly_settings', 'zupportly_view_page', 'esc_url_raw' );
} );

/* ------------------------------------------------------------------
   List Table Tweaks
------------------------------------------------------------------ */
function zupportly_remove_row_actions( $actions, $post ) {
	if ( 'zupportly_ticket' !== $post->post_type ) return $actions;
	unset( $actions['edit'], $actions['inline hide-if-no-js'] );
	$actions['view'] = '<a href="' . esc_url( get_edit_post_link( $post->ID ) ) . '">'
		. esc_html__( 'View / Reply', 'zupportly' ) . '</a>';
	return $actions;
}
add_filter( 'post_row_actions', 'zupportly_remove_row_actions', 10, 2 );

function zupportly_remove_bulk_actions( $actions ) {
	unset( $actions['edit'] );
	return $actions;
}
add_filter( 'bulk_actions-edit-zupportly_ticket', 'zupportly_remove_bulk_actions' );

/* ------------------------------------------------------------------
   Ticket Number + Status Filter
------------------------------------------------------------------ */
function zupportly_add_ticket_number_filter( $post_type ) {
	if ( 'zupportly_ticket' !== $post_type ) return;
	$number_value = isset( $_GET['zupportly_ticket_number'] )
		? sanitize_text_field( wp_unslash( $_GET['zupportly_ticket_number'] ) ) : '';
	echo '<input type="text" name="zupportly_ticket_number" '
		. 'placeholder="' . esc_attr__( 'Search by Ticket Number', 'zupportly' ) . '" '
		. 'value="' . esc_attr( $number_value ) . '">';

	$current_status = isset( $_GET['zupportly_status_filter'] ) ? sanitize_key( $_GET['zupportly_status_filter'] ) : '';
	$statuses = array( '' => __( 'All Statuses', 'zupportly' ), 'new' => __( 'New', 'zupportly' ),
		'progress' => __( 'In Progress', 'zupportly' ), 'solved' => __( 'Solved', 'zupportly' ),
		'closed' => __( 'Closed', 'zupportly' ) );
	echo '<select name="zupportly_status_filter">';
	foreach ( $statuses as $val => $label ) {
		echo '<option value="' . esc_attr( $val ) . '"' . selected( $current_status, $val, false ) . '>'
			. esc_html( $label ) . '</option>';
	}
	echo '</select>';
}
add_action( 'restrict_manage_posts', 'zupportly_add_ticket_number_filter' );

function zupportly_filter_tickets_by_number( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'zupportly_ticket' !== $query->get( 'post_type' ) ) return;
	$mq = array( 'relation' => 'AND' );
	$has = false;
	if ( ! empty( $_GET['zupportly_ticket_number'] ) ) {
		$mq[] = array( 'key' => '_zupportly_ticket_number',
			'value' => sanitize_text_field( wp_unslash( $_GET['zupportly_ticket_number'] ) ), 'compare' => '=' );
		$has = true;
	}
	if ( ! empty( $_GET['zupportly_status_filter'] ) ) {
		$mq[] = array( 'key' => '_zupportly_status',
			'value' => sanitize_key( $_GET['zupportly_status_filter'] ), 'compare' => '=' );
		$has = true;
	}
	if ( $has ) {
		$existing = (array) $query->get( 'meta_query' );
		if ( ! empty( $existing ) ) $mq = array_merge( $mq, $existing );
		$query->set( 'meta_query', $mq );
	}
}
add_filter( 'pre_get_posts', 'zupportly_filter_tickets_by_number' );

/* ------------------------------------------------------------------
   Meta Boxes
------------------------------------------------------------------ */
function zupportly_add_meta_boxes() {
	add_meta_box( 'zupportly_details',    __( 'Ticket Details',  'zupportly' ), 'zupportly_details_callback',    'zupportly_ticket', 'normal', 'high' );
	add_meta_box( 'zupportly_content',    __( 'Ticket Message',  'zupportly' ), 'zupportly_content_callback',    'zupportly_ticket', 'normal', 'high' );
	add_meta_box( 'zupportly_replies',    __( 'Conversation',     'zupportly' ), 'zupportly_replies_callback',    'zupportly_ticket', 'normal', 'high' );
	add_meta_box( 'zupportly_status',     __( 'Status',           'zupportly' ), 'zupportly_status_callback',     'zupportly_ticket', 'side',   'high' );
	add_meta_box( 'zupportly_assignment', __( 'Agent Assignment', 'zupportly' ), 'zupportly_assignment_callback', 'zupportly_ticket', 'side',   'high' );
}
add_action( 'add_meta_boxes', 'zupportly_add_meta_boxes' );

/* ---- Ticket Details ---- */
function zupportly_details_callback( $post ) {
	$name         = (string) get_post_meta( $post->ID, '_zupportly_name',             true );
	$email        = (string) get_post_meta( $post->ID, '_zupportly_email',            true );
	$ticket_nr    = (string) get_post_meta( $post->ID, '_zupportly_ticket_number',    true );
	$created_by   = (string) get_post_meta( $post->ID, '_zupportly_created_by',       true );
	$assigned_uid = absint(  get_post_meta( $post->ID, '_zupportly_assigned_user_id', true ) );
	$image_id     = absint(  get_post_meta( $post->ID, '_zupportly_image_id',         true ) );
	$status       = (string) get_post_meta( $post->ID, '_zupportly_status',           true ) ?: 'new';
	$status_labels = array( 'new'=>'New','progress'=>'In Progress','solved'=>'Solved','closed'=>'Closed' );
	$date         = get_the_date( 'M j, Y · g:i a', $post );

	$assigned_name = __( 'Unassigned', 'zupportly' );
	$assigned_uid_for_avatar = 0;
	if ( $assigned_uid ) {
		$u = get_userdata( $assigned_uid );
		if ( $u ) { $assigned_name = $u->display_name; $assigned_uid_for_avatar = $assigned_uid; }
	}
	?>
	<div class="zt-details-grid">
		<div class="zt-detail-row">
			<span class="zt-detail-label"><span class="dashicons dashicons-tickets-alt"></span> <?php esc_html_e( 'Ticket #', 'zupportly' ); ?></span>
			<span class="zt-detail-value"><code class="zt-ticket-nr"><?php echo esc_html( $ticket_nr ); ?></code></span>
		</div>
		<div class="zt-detail-row">
			<span class="zt-detail-label"><span class="dashicons dashicons-calendar-alt"></span> <?php esc_html_e( 'Opened', 'zupportly' ); ?></span>
			<span class="zt-detail-value"><?php echo esc_html( $date ); ?></span>
		</div>
		<div class="zt-detail-row">
			<span class="zt-detail-label"><span class="dashicons dashicons-admin-users"></span> <?php esc_html_e( 'Customer', 'zupportly' ); ?></span>
			<span class="zt-detail-value">
				<strong><?php echo esc_html( $name ); ?></strong>
				<a href="mailto:<?php echo esc_attr( $email ); ?>" class="zt-email-link"><?php echo esc_html( $email ); ?></a>
			</span>
		</div>
		<div class="zt-detail-row">
			<span class="zt-detail-label"><span class="dashicons dashicons-groups"></span> <?php esc_html_e( 'Assigned Agent', 'zupportly' ); ?></span>
			<span class="zt-detail-value">
				<?php if ( $assigned_uid_for_avatar ) {
					echo zupportly_agent_avatar_html( $assigned_uid_for_avatar, $assigned_name, 22 );
				} ?>
				<span class="et-agent-chip"><?php echo esc_html( $assigned_name ); ?></span>
			</span>
		</div>
		<div class="zt-detail-row">
			<span class="zt-detail-label"><span class="dashicons dashicons-tag"></span> <?php esc_html_e( 'Status', 'zupportly' ); ?></span>
			<span class="zt-detail-value">
				<span class="et-status-badge et-status-<?php echo esc_attr( $status ); ?>">
					<?php echo esc_html( isset( $status_labels[$status] ) ? $status_labels[$status] : ucfirst( $status ) ); ?>
				</span>
			</span>
		</div>
		<?php if ( $created_by ) : ?>
		<div class="zt-detail-row">
			<span class="zt-detail-label"><span class="dashicons dashicons-edit"></span> <?php esc_html_e( 'Created By', 'zupportly' ); ?></span>
			<span class="zt-detail-value"><span class="et-agent-chip"><?php echo esc_html( $created_by ); ?></span></span>
		</div>
		<?php endif;
		if ( $image_id ) :
			$url = wp_get_attachment_url( $image_id );
			if ( $url ) : ?>
		<div class="zt-detail-row">
			<span class="zt-detail-label"><span class="dashicons dashicons-format-image"></span> <?php esc_html_e( 'Attachment', 'zupportly' ); ?></span>
			<span class="zt-detail-value">
				<a href="<?php echo esc_url( $url ); ?>" target="_blank" class="zt-attachment-thumb">
					<img src="<?php echo esc_url( $url ); ?>" alt="<?php esc_attr_e( 'Ticket Image', 'zupportly' ); ?>">
				</a>
			</span>
		</div>
		<?php endif; endif; ?>
	</div>
	<?php
}

/* ---- Ticket Message ---- */
function zupportly_content_callback( $post ) {
	$message = (string) get_post_meta( $post->ID, '_zupportly_message', true );
	echo '<div class="zt-message-body">' . nl2br( esc_html( $message ) ) . '</div>';
}

/* ---- Replies / Conversation ---- */
function zupportly_replies_callback( $post ) {
	$replies   = (array) get_post_meta( $post->ID, '_zupportly_replies', true );
	$email     = (string) get_post_meta( $post->ID, '_zupportly_email', true );
	$can_reply = zupportly_current_user_can_reply( $post->ID );

	// Conversation thread
	if ( ! empty( $replies ) ) {
		echo '<div class="zt-conversation">';
		foreach ( $replies as $reply ) {
			$is_agent   = isset( $reply['author'] ) && 'agent' === $reply['author'];
			$author     = $is_agent ? ( isset( $reply['agent_name'] ) ? $reply['agent_name'] : __( 'Agent', 'zupportly' ) ) : __( 'Customer', 'zupportly' );
			$text       = isset( $reply['text'] ) ? $reply['text'] : ( is_string( $reply ) ? $reply : '' );
			$img_id     = isset( $reply['image_id'] ) ? absint( $reply['image_id'] ) : 0;
			$row_class  = $is_agent ? 'zt-msg-agent' : 'zt-msg-customer';
			$avatar_cls = $is_agent ? 'zt-avatar-agent' : 'zt-avatar-customer';
			$initials   = strtoupper( mb_substr( $author, 0, 1 ) );
			?>
			<div class="zt-msg-row <?php echo esc_attr( $row_class ); ?>">
				<div class="zt-msg-avatar <?php echo esc_attr( $avatar_cls ); ?>"><?php echo esc_html( $initials ); ?></div>
				<div class="zt-msg-bubble">
					<div class="zt-msg-author"><?php echo esc_html( $author ); ?></div>
					<div class="zt-msg-text"><?php echo nl2br( esc_html( $text ) ); ?></div>
					<?php if ( $img_id ) {
						$img_url = wp_get_attachment_url( $img_id );
						if ( $img_url ) echo '<a href="' . esc_url( $img_url ) . '" target="_blank" class="zt-msg-image-wrap"><img src="' . esc_url( $img_url ) . '" alt=""></a>';
					} ?>
				</div>
			</div>
			<?php
		}
		echo '</div>';
	} elseif ( empty( $replies ) ) {
		echo '<div class="zt-no-replies"><span class="dashicons dashicons-format-chat"></span><p>' . esc_html__( 'No replies yet. Be the first to respond.', 'zupportly' ) . '</p></div>';
	}

	// Permission notice
	if ( ! $can_reply ) {
		$assigned_uid  = absint( get_post_meta( $post->ID, '_zupportly_assigned_user_id', true ) );
		$assigned_name = '';
		if ( $assigned_uid ) {
			$u = get_userdata( $assigned_uid );
			$assigned_name = $u ? $u->display_name : __( 'another agent', 'zupportly' );
		} else {
			$assigned_name = (string) get_post_meta( $post->ID, '_zupportly_agent_name', true );
		}
		echo '<div class="zupportly-reply-blocked">'
			. '<span class="dashicons dashicons-lock"></span>'
			. sprintf( esc_html__( 'This ticket is assigned to %s. Only that agent or an admin can reply.', 'zupportly' ),
				'<strong>' . esc_html( $assigned_name ) . '</strong>' )
			. '</div>';
		return;
	}

	// Reply form
	$current_user_name = wp_get_current_user()->display_name;
	?>
	<div class="zt-reply-form-wrap">
		<div class="zt-reply-form-header"><?php esc_html_e( 'Add Reply', 'zupportly' ); ?></div>
		<div class="zt-reply-composer">
			<textarea name="zupportly_new_reply" id="zupportly_new_reply" rows="5"
				placeholder="<?php esc_attr_e( 'Type your reply here...', 'zupportly' ); ?>"></textarea>
		</div>
		<div class="zt-reply-toolbar">
			<label for="zupportly-admin-image" class="zt-attach-btn" title="<?php esc_attr_e( 'Attach Image', 'zupportly' ); ?>">
				<span class="dashicons dashicons-camera"></span> <?php esc_html_e( 'Attach Image', 'zupportly' ); ?>
				<input type="file" id="zupportly-admin-image" name="admin_image" accept="image/*" style="display:none;">
			</label>
			<div class="zt-reply-as">
				<span class="dashicons dashicons-admin-users"></span>
				<?php esc_html_e( 'Replying as:', 'zupportly' ); ?>
				<strong><?php echo esc_html( $current_user_name ); ?></strong>
				&rarr;
				<code><?php echo esc_html( $email ); ?></code>
			</div>
		</div>
	</div>
	<?php
}

/* ---- Status sidebar ---- */
function zupportly_status_callback( $post ) {
	$status = (string) get_post_meta( $post->ID, '_zupportly_status', true ) ?: 'new';
	wp_nonce_field( 'zupportly_status_nonce', 'zupportly_status_nonce' );
	?>
	<select name="zupportly_status" class="widefat">
		<option value="new"      <?php selected( $status, 'new' );      ?>><?php esc_html_e( 'New',         'zupportly' ); ?></option>
		<option value="progress" <?php selected( $status, 'progress' ); ?>><?php esc_html_e( 'In Progress', 'zupportly' ); ?></option>
		<option value="solved"   <?php selected( $status, 'solved' );   ?>><?php esc_html_e( 'Solved',      'zupportly' ); ?></option>
		<option value="closed"   <?php selected( $status, 'closed' );   ?>><?php esc_html_e( 'Closed',      'zupportly' ); ?></option>
	</select>
	<div style="margin-top:10px;text-align:center;">
		<?php $labels = array('new'=>'New','progress'=>'In Progress','solved'=>'Solved','closed'=>'Closed'); ?>
		<span class="et-status-badge et-status-<?php echo esc_attr($status); ?>" id="zupportly-status-badge">
			<?php echo esc_html( isset($labels[$status]) ? $labels[$status] : ucfirst($status) ); ?>
		</span>
	</div>
	<?php
}

/* ---- Assignment sidebar — any agent OR admin can transfer ---- */
function zupportly_assignment_callback( $post ) {
	$assigned_uid  = absint( get_post_meta( $post->ID, '_zupportly_assigned_user_id', true ) );
	$agent_users   = zupportly_get_agent_wp_users();
	$assigned_name = __( 'Unassigned', 'zupportly' );
	$assigned_uid_for_avatar = 0;
	if ( $assigned_uid ) {
		$u = get_userdata( $assigned_uid );
		if ( $u ) { $assigned_name = $u->display_name; $assigned_uid_for_avatar = $assigned_uid; }
	}
	wp_nonce_field( 'zupportly_assignment_nonce', 'zupportly_assignment_nonce' );
	?>
	<p class="zupportly-current-agent">
		<strong><?php esc_html_e( 'Assigned To:', 'zupportly' ); ?></strong><br>
		<span style="display:inline-flex;align-items:center;gap:6px;margin-top:6px;">
			<?php if ( $assigned_uid_for_avatar ) echo zupportly_agent_avatar_html( $assigned_uid_for_avatar, $assigned_name, 24 ); ?>
			<span class="et-assigned-agent-badge"><?php echo esc_html( $assigned_name ); ?></span>
		</span>
	</p>
	<?php /* Any agent or admin can transfer */ if ( zupportly_current_user_is_agent() ) : ?>
	<label for="zupportly_transfer_agent"><strong><?php esc_html_e( 'Transfer / Assign To:', 'zupportly' ); ?></strong></label>
	<select name="zupportly_transfer_agent" id="zupportly_transfer_agent" class="widefat" style="margin-top:5px;">
		<option value=""><?php esc_html_e( '— Keep Current —', 'zupportly' ); ?></option>
		<?php foreach ( $agent_users as $u ) :
			$is_current = ( $u->ID === $assigned_uid );
			?>
			<option value="<?php echo esc_attr( $u->ID ); ?>" <?php disabled( $is_current ); ?>>
				<?php echo esc_html( $u->display_name ); ?>
				<?php if ( $is_current ) echo ' (' . esc_html__( 'current', 'zupportly' ) . ')'; ?>
			</option>
		<?php endforeach; ?>
	</select>
	<p class="description" style="margin-top:6px;font-size:12px;">
		<?php esc_html_e( 'Selecting an agent reassigns this ticket and notifies them by email.', 'zupportly' ); ?>
	</p>
	<?php endif; ?>
	<?php
}

/* ------------------------------------------------------------------
   Save: status, assignment, reply
   Auto-assign on reply if unassigned.
------------------------------------------------------------------ */
function zupportly_save_status_and_reply( $post_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
	if ( empty( $_POST['zupportly_status_nonce'] )
		|| ! wp_verify_nonce( sanitize_key( $_POST['zupportly_status_nonce'] ), 'zupportly_status_nonce' ) ) return;
	if ( ! current_user_can( 'edit_post', $post_id ) ) return;

	// Status
	$old_status = (string) get_post_meta( $post_id, '_zupportly_status', true );
	$new_status = isset( $_POST['zupportly_status'] ) ? sanitize_key( $_POST['zupportly_status'] ) : 'new';
	update_post_meta( $post_id, '_zupportly_status', $new_status );

	if ( 'closed' === $new_status && 'closed' !== $old_status ) {
		$cust_email    = (string) get_post_meta( $post_id, '_zupportly_email', true );
		$ticket_number = (string) get_post_meta( $post_id, '_zupportly_ticket_number', true );
		$view_page     = esc_url_raw( get_option( 'zupportly_view_page', '' ) );
		$subject = sprintf( __( 'Your Ticket %s Has Been Closed', 'zupportly' ), $ticket_number );
		$body    = get_bloginfo( 'name' ) . "\n\n";
		$body   .= sprintf( __( 'Your ticket %s has been closed.', 'zupportly' ), $ticket_number ) . "\n\n";
		if ( $view_page ) $body .= __( 'View your ticket: ', 'zupportly' ) . esc_url( $view_page );
		wp_mail( $cust_email, $subject, $body );
	}

	// Transfer — allowed for any agent or admin
	if ( zupportly_current_user_is_agent()
		&& ! empty( $_POST['zupportly_assignment_nonce'] )
		&& wp_verify_nonce( sanitize_key( $_POST['zupportly_assignment_nonce'] ), 'zupportly_assignment_nonce' )
		&& isset( $_POST['zupportly_transfer_agent'] )
		&& '' !== $_POST['zupportly_transfer_agent'] ) {

		$new_uid  = absint( $_POST['zupportly_transfer_agent'] );
		$new_user = get_userdata( $new_uid );

		if ( $new_user && in_array( 'ticket_agent', (array) $new_user->roles, true ) ) {
			$old_uid  = absint( get_post_meta( $post_id, '_zupportly_assigned_user_id', true ) );
			$old_user = $old_uid ? get_userdata( $old_uid ) : null;
			$old_name = $old_user ? $old_user->display_name
				: (string) get_post_meta( $post_id, '_zupportly_agent_name', true );

			update_post_meta( $post_id, '_zupportly_assigned_user_id', $new_uid );
			update_post_meta( $post_id, '_zupportly_agent_name',       $new_user->display_name );
			update_post_meta( $post_id, '_zupportly_agent_email',      $new_user->user_email );

			$ticket_number = (string) get_post_meta( $post_id, '_zupportly_ticket_number', true );
			$subject = sprintf( __( 'Ticket %s Assigned to You', 'zupportly' ), $ticket_number );
			$body    = get_bloginfo( 'name' ) . "\n\n";
			$body   .= sprintf( __( 'Hello %1$s, ticket %2$s has been assigned to you', 'zupportly' ),
				$new_user->display_name, $ticket_number );
			if ( $old_name ) $body .= sprintf( __( ' (transferred from %s)', 'zupportly' ), $old_name );
			$body .= ".\n\n" . __( 'Manage tickets: ', 'zupportly' ) . admin_url( 'admin.php?page=zupportly-dashboard' );
			wp_mail( $new_user->user_email, $subject, $body );
		}
	}

	// Reply
	if ( empty( $_POST['zupportly_new_reply'] ) ) return;
	if ( ! zupportly_current_user_can_reply( $post_id ) ) return;

	$reply_text = sanitize_textarea_field( wp_unslash( $_POST['zupportly_new_reply'] ) );
	$current_user = wp_get_current_user();
	$agent_name   = $current_user->display_name;

	// Auto-assign unassigned ticket to the replying agent
	$assigned_uid = absint( get_post_meta( $post_id, '_zupportly_assigned_user_id', true ) );
	if ( ! $assigned_uid && current_user_can( 'zupportly_agent' ) ) {
		update_post_meta( $post_id, '_zupportly_assigned_user_id', $current_user->ID );
		update_post_meta( $post_id, '_zupportly_agent_name',       $current_user->display_name );
		update_post_meta( $post_id, '_zupportly_agent_email',      $current_user->user_email );
	}

	// Image upload
	$image_id = 0;
	if ( ! empty( $_FILES['admin_image']['name'] ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$upload = wp_handle_upload( $_FILES['admin_image'], array( 'test_form' => false ) );
		if ( empty( $upload['error'] ) && ! empty( $upload['file'] ) ) {
			$attach   = array( 'post_mime_type'=>$upload['type'],
				'post_title'=>sanitize_file_name($_FILES['admin_image']['name']),
				'post_content'=>'', 'post_status'=>'inherit' );
			$image_id = wp_insert_attachment( $attach, $upload['file'] );
			if ( ! is_wp_error( $image_id ) )
				wp_update_attachment_metadata( $image_id, wp_generate_attachment_metadata( $image_id, $upload['file'] ) );
			else $image_id = 0;
		}
	}

	$replies   = (array) get_post_meta( $post_id, '_zupportly_replies', true );
	$replies[] = array( 'author'=>'agent', 'text'=>$reply_text, 'image_id'=>$image_id, 'agent_name'=>$agent_name );
	update_post_meta( $post_id, '_zupportly_replies', $replies );

	$cust_email    = (string) get_post_meta( $post_id, '_zupportly_email', true );
	$ticket_number = (string) get_post_meta( $post_id, '_zupportly_ticket_number', true );
	$view_page     = esc_url_raw( get_option( 'zupportly_view_page', '' ) );
	$subject = sprintf( __( 'Reply to Your Ticket %s', 'zupportly' ), $ticket_number );
	$body    = get_bloginfo( 'name' ) . "\n\n";
	$body   .= sprintf( __( 'New reply from %s:', 'zupportly' ), esc_html( $agent_name ) ) . "\n\n";
	$body   .= esc_textarea( $reply_text ) . "\n\n";
	if ( $image_id ) {
		$img_url = wp_get_attachment_url( $image_id );
		if ( $img_url ) $body .= __( 'Attached: ', 'zupportly' ) . esc_url( $img_url ) . "\n\n";
	}
	if ( $view_page ) $body .= __( 'View ticket: ', 'zupportly' ) . esc_url( $view_page );
	wp_mail( $cust_email, $subject, $body );
}
add_action( 'save_post_zupportly_ticket', 'zupportly_save_status_and_reply' );

/* ------------------------------------------------------------------
   Redesigned ticket list columns
------------------------------------------------------------------ */
function zupportly_columns( $columns ) {
	return array(
		'cb'            => $columns['cb'],
		'ticket_number' => __( 'Ticket #',      'zupportly' ),
		'title'         => __( 'Subject',        'zupportly' ),
		'customer'      => __( 'Customer',       'zupportly' ),
		'agent'         => __( 'Agent',          'zupportly' ),
		'status'        => __( 'Status',         'zupportly' ),
		'date'          => __( 'Date',           'zupportly' ),
	);
}
add_filter( 'manage_zupportly_ticket_posts_columns', 'zupportly_columns' );

/* Inject inline column widths — overrides WP's table-layout:fixed colgroup */
add_action( 'admin_head', function () {
	$screen = get_current_screen();
	if ( ! $screen || 'edit-zupportly_ticket' !== $screen->id ) return;
	echo '<style>
	.post-type-zupportly_ticket .wp-list-table { table-layout:auto !important; width:100% !important; }
	.post-type-zupportly_ticket .wp-list-table colgroup,
	.post-type-zupportly_ticket .wp-list-table col { width:auto !important; }
	.post-type-zupportly_ticket .wp-list-table .column-cb            { width:36px  !important; }
	.post-type-zupportly_ticket .wp-list-table .column-ticket_number { width:130px !important; }
	.post-type-zupportly_ticket .wp-list-table .column-title         { min-width:160px !important; }
	.post-type-zupportly_ticket .wp-list-table .column-customer      { width:190px !important; }
	.post-type-zupportly_ticket .wp-list-table .column-agent         { width:150px !important; }
	.post-type-zupportly_ticket .wp-list-table .column-status        { width:125px !important; }
	.post-type-zupportly_ticket .wp-list-table .column-date          { width:100px !important; }
	</style>';
} );

function zupportly_custom_column( $column, $post_id ) {
	switch ( $column ) {
		case 'ticket_number':
			$nr = get_post_meta( $post_id, '_zupportly_ticket_number', true );
			echo '<span class="zt-nr-chip">' . esc_html( $nr ) . '</span>';
			break;
		case 'customer':
			$name  = get_post_meta( $post_id, '_zupportly_name', true );
			$email = get_post_meta( $post_id, '_zupportly_email', true );
			echo '<div class="zt-customer-cell">'
				. '<strong>' . esc_html( $name ) . '</strong>'
				. '<span>' . esc_html( $email ) . '</span>'
				. '</div>';
			break;
		case 'agent':
			$uid  = absint( get_post_meta( $post_id, '_zupportly_assigned_user_id', true ) );
			$name = '';
			if ( $uid ) {
				$u = get_userdata( $uid );
				$name = $u ? $u->display_name : '';
			}
			if ( ! $name ) $name = (string) get_post_meta( $post_id, '_zupportly_agent_name', true );
			if ( $name ) {
				$av_html = $uid ? zupportly_agent_avatar_html( $uid, $name, 24 ) : '';
				echo '<div class="zt-agent-cell">' . $av_html
					. '<span class="et-agent-chip">' . esc_html( $name ) . '</span></div>';
			} else {
				echo '<span class="zt-unassigned">' . esc_html__( 'Unassigned', 'zupportly' ) . '</span>';
			}
			break;
		case 'status':
			$status = get_post_meta( $post_id, '_zupportly_status', true ) ?: 'new';
			$labels = array('new'=>'New','progress'=>'In Progress','solved'=>'Solved','closed'=>'Closed');
			echo '<span class="et-status-badge et-status-' . esc_attr( $status ) . '">'
				. esc_html( isset($labels[$status]) ? $labels[$status] : ucfirst($status) ) . '</span>';
			break;
		case 'date':
			echo '<span class="zt-date-cell">' . esc_html( get_the_date( 'M j, Y', $post_id ) ) . '</span>';
			break;
	}
}
add_action( 'manage_zupportly_ticket_posts_custom_column', 'zupportly_custom_column', 10, 2 );

/* ------------------------------------------------------------------
   Admin Menus
   Desired order:  Dashboard | All Tickets | Create Ticket | Settings
   WordPress auto-creates a first submenu item matching the parent
   (slug: edit.php?post_type=zupportly_ticket) — we rename it to
   "All Tickets" and reorder everything via the global $submenu array.
------------------------------------------------------------------ */
function zupportly_add_admin_menu() {
	// Dashboard: admin + agent
	add_submenu_page(
		'edit.php?post_type=zupportly_ticket',
		__( 'Dashboard', 'zupportly' ),
		__( '📊 Dashboard', 'zupportly' ),
		'zupportly_agent',
		'zupportly-dashboard',
		'zupportly_agent_dashboard_page'
	);

	// Create Ticket: admin + agent
	add_submenu_page(
		'edit.php?post_type=zupportly_ticket',
		__( 'Create Ticket', 'zupportly' ),
		__( '✏️ Create Ticket', 'zupportly' ),
		'zupportly_agent',
		'zupportly-create-ticket',
		'zupportly_create_ticket_page'
	);

	// Settings: admin-only
	add_submenu_page(
		'edit.php?post_type=zupportly_ticket',
		__( 'Settings', 'zupportly' ),
		__( '⚙️ Settings', 'zupportly' ),
		'manage_options',
		'zupportly',
		'zupportly_settings_page'
	);
}
add_action( 'admin_menu', 'zupportly_add_admin_menu' );

/**
 * Rename the first auto-generated submenu item ("Zupportly") to "All Tickets"
 * and reorder so the menu reads: Dashboard | All Tickets | Create Ticket | Settings
 */
add_action( 'admin_menu', function () {
	global $submenu;
	$parent = 'edit.php?post_type=zupportly_ticket';
	if ( empty( $submenu[ $parent ] ) ) return;

	// Rename the auto-created first item (WP sets it to the CPT menu_name)
	foreach ( $submenu[ $parent ] as &$item ) {
		if ( isset( $item[2] ) && $item[2] === $parent ) {
			$item[0] = '🎫 ' . __( 'All Tickets', 'zupportly' );
			break;
		}
	}
	unset( $item );

	// Reorder: Dashboard(zupportly-dashboard) → All Tickets(parent) → Create Ticket → Settings
	$order = array(
		'zupportly-dashboard',
		$parent,
		'zupportly-create-ticket',
		'zupportly',
	);
	$indexed = array();
	foreach ( $submenu[ $parent ] as $entry ) {
		if ( isset( $entry[2] ) ) {
			$indexed[ $entry[2] ] = $entry;
		}
	}
	$sorted = array();
	foreach ( $order as $slug ) {
		if ( isset( $indexed[ $slug ] ) ) {
			$sorted[] = $indexed[ $slug ];
			unset( $indexed[ $slug ] );
		}
	}
	// Append any remaining items not in our order list
	foreach ( $indexed as $extra ) {
		$sorted[] = $extra;
	}
	$submenu[ $parent ] = $sorted;
}, 99 );

// Grant admin manage_options users the zupportly_agent cap so they access the sub-pages
add_filter( 'user_has_cap', 'zupportly_grant_admin_agent_cap', 10, 4 );
function zupportly_grant_admin_agent_cap( $allcaps, $caps, $args, $user ) {
	if ( ! empty( $allcaps['manage_options'] ) ) {
		$allcaps['zupportly_agent'] = true;
	}
	return $allcaps;
}

/* ------------------------------------------------------------------
   Create Ticket on Customer's Behalf
------------------------------------------------------------------ */
function zupportly_create_ticket_page() {
	if ( ! zupportly_current_user_is_agent() ) wp_die( esc_html__( 'Access denied.', 'zupportly' ) );

	$agent_users = zupportly_get_agent_wp_users();
	$current_uid = get_current_user_id();
	$error = $success = '';

	if ( isset( $_POST['zupportly_create_behalf_nonce'] )
		&& wp_verify_nonce( sanitize_key( $_POST['zupportly_create_behalf_nonce'] ), 'zupportly_create_behalf' ) ) {

		$c_name     = isset( $_POST['customer_name'] )    ? sanitize_text_field( wp_unslash( $_POST['customer_name'] ) )        : '';
		$c_email    = isset( $_POST['customer_email'] )   ? sanitize_email( wp_unslash( $_POST['customer_email'] ) )            : '';
		$c_message  = isset( $_POST['customer_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['customer_message'] ) ) : '';
		$c_subject  = isset( $_POST['customer_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_subject'] ) )     : '';
		$assign_uid = isset( $_POST['assigned_agent'] )   ? absint( $_POST['assigned_agent'] )                                   : 0;

		if ( ! $c_name || ! $c_email || ! $c_message || ! is_email( $c_email ) ) {
			$error = __( 'Please fill in all required fields with a valid email.', 'zupportly' );
		} elseif ( ! $assign_uid ) {
			$error = __( 'Please select an agent to assign the ticket to.', 'zupportly' );
		} else {
			$assign_user = get_userdata( $assign_uid );
			if ( ! $assign_user ) {
				$error = __( 'Selected user not found.', 'zupportly' );
			} else {
				$ticket_number = 'ZT-' . strtoupper( wp_generate_password( 8, false, false ) );
				$title         = $c_subject ?: sprintf( __( 'Ticket from %s', 'zupportly' ), $c_name );
				$creator       = wp_get_current_user()->display_name;
				$post_id = wp_insert_post( array( 'post_type'=>'zupportly_ticket','post_title'=>$title,'post_status'=>'publish' ) );
				if ( ! is_wp_error( $post_id ) ) {
					update_post_meta( $post_id, '_zupportly_ticket_number',    $ticket_number );
					update_post_meta( $post_id, '_zupportly_name',             $c_name );
					update_post_meta( $post_id, '_zupportly_email',            $c_email );
					update_post_meta( $post_id, '_zupportly_assigned_user_id', $assign_uid );
					update_post_meta( $post_id, '_zupportly_agent_name',       $assign_user->display_name );
					update_post_meta( $post_id, '_zupportly_agent_email',      $assign_user->user_email );
					update_post_meta( $post_id, '_zupportly_message',          $c_message );
					update_post_meta( $post_id, '_zupportly_status',           'new' );
					update_post_meta( $post_id, '_zupportly_replies',          array() );
					update_post_meta( $post_id, '_zupportly_created_by',       $creator );
					if ( ! empty( $_FILES['customer_image']['name'] ) ) {
						require_once ABSPATH . 'wp-admin/includes/image.php';
						require_once ABSPATH . 'wp-admin/includes/file.php';
						require_once ABSPATH . 'wp-admin/includes/media.php';
						$upload = wp_handle_upload( $_FILES['customer_image'], array( 'test_form'=>false ) );
						if ( empty( $upload['error'] ) && ! empty( $upload['file'] ) ) {
							$att = array('post_mime_type'=>$upload['type'],'post_title'=>sanitize_file_name($_FILES['customer_image']['name']),'post_content'=>'','post_status'=>'inherit');
							$img_id = wp_insert_attachment( $att, $upload['file'] );
							if ( ! is_wp_error($img_id) ) {
								wp_update_attachment_metadata($img_id,wp_generate_attachment_metadata($img_id,$upload['file']));
								update_post_meta($post_id,'_zupportly_image_id',$img_id);
							}
						}
					}
					$view_page = esc_url_raw( get_option( 'zupportly_view_page', '' ) );
					$subj = sprintf( __( 'Your Support Ticket %s Has Been Created', 'zupportly' ), $ticket_number );
					$bdy  = get_bloginfo('name') . "\n\nA support ticket has been opened on your behalf.\n";
					$bdy .= __('Ticket Number: ','zupportly') . $ticket_number . "\n";
					$bdy .= __('Subject: ','zupportly') . $title . "\n\n";
					if ( $view_page ) $bdy .= __('View ticket: ','zupportly') . esc_url($view_page);
					wp_mail( $c_email, $subj, $bdy );
					$success = sprintf( __('Ticket <strong>%1$s</strong> created! <a href="%2$s">View ticket &rarr;</a>','zupportly'),
						esc_html($ticket_number), esc_url(get_edit_post_link($post_id)) );
				} else {
					$error = __('Failed to create ticket.','zupportly');
				}
			}
		}
	}
	?>
	<div class="wrap zupportly-settings-wrap">
		<div class="zupportly-page-header">
			<div class="zupportly-header-icon"><span class="dashicons dashicons-tickets-alt"></span></div>
			<div class="zupportly-header-text">
				<h1><?php esc_html_e('Create Ticket for Customer','zupportly'); ?></h1>
				<p><?php esc_html_e('Open a support ticket on behalf of a customer.','zupportly'); ?></p>
			</div>
		</div>
		<?php if ($error) echo '<div class="zupportly-notice zupportly-notice-error"><span class="dashicons dashicons-warning"></span>' . esc_html($error) . '</div>'; ?>
		<?php if ($success) echo '<div class="zupportly-notice zupportly-notice-success"><span class="dashicons dashicons-yes-alt"></span>' . wp_kses($success,array('strong'=>array(),'a'=>array('href'=>array()))) . '</div>'; ?>
		<div class="zupportly-card">
			<div class="zupportly-card-header">
				<span class="dashicons dashicons-admin-users"></span>
				<div><h2><?php esc_html_e('Customer Information','zupportly'); ?></h2>
				<p><?php esc_html_e("Enter the customer's details and the issue they face.",'zupportly'); ?></p></div>
			</div>
			<div class="zupportly-card-body">
				<form method="post" enctype="multipart/form-data">
					<?php wp_nonce_field('zupportly_create_behalf','zupportly_create_behalf_nonce'); ?>
					<div class="zupportly-form-grid">
						<div class="zupportly-field-group">
							<label><?php esc_html_e('Customer Name *','zupportly'); ?></label>
							<input type="text" name="customer_name" required value="<?php echo isset($_POST['customer_name'])?esc_attr(sanitize_text_field($_POST['customer_name'])):''; ?>" placeholder="Full name">
						</div>
						<div class="zupportly-field-group">
							<label><?php esc_html_e('Customer Email *','zupportly'); ?></label>
							<input type="email" name="customer_email" required value="<?php echo isset($_POST['customer_email'])?esc_attr(sanitize_email($_POST['customer_email'])):''; ?>" placeholder="customer@example.com">
						</div>
					</div>
					<div class="zupportly-field-group" style="margin-top:16px;">
						<label><?php esc_html_e('Subject','zupportly'); ?></label>
						<input type="text" name="customer_subject" value="<?php echo isset($_POST['customer_subject'])?esc_attr(sanitize_text_field($_POST['customer_subject'])):''; ?>" placeholder="Brief description">
					</div>
					<div class="zupportly-field-group" style="margin-top:16px;">
						<label><?php esc_html_e('Message *','zupportly'); ?></label>
						<textarea name="customer_message" rows="6" required placeholder="Describe the issue..."><?php echo isset($_POST['customer_message'])?esc_textarea(sanitize_textarea_field($_POST['customer_message'])):''; ?></textarea>
					</div>
					<div class="zupportly-form-grid" style="margin-top:16px;">
						<div class="zupportly-field-group">
							<label><?php esc_html_e('Assign To Agent *','zupportly'); ?></label>
							<div class="zt-agent-picker">
								<?php foreach ($agent_users as $u) :
									$is_self = ($u->ID === $current_uid);
									$sel_val = isset($_POST['assigned_agent']) ? absint($_POST['assigned_agent']) : $current_uid;
									$checked = ($sel_val === $u->ID) ? 'checked' : '';
									$av = zupportly_agent_avatar_html($u->ID, $u->display_name, 32);
									?>
									<label class="zt-agent-option <?php echo $checked ? 'zt-agent-selected' : ''; ?>">
										<input type="radio" name="assigned_agent" value="<?php echo esc_attr($u->ID); ?>" <?php echo $checked; ?> required>
										<?php echo $av; ?>
										<span><?php echo esc_html($u->display_name); ?><?php if ($is_self) echo ' <em>(you)</em>'; ?></span>
									</label>
								<?php endforeach; ?>
							</div>
						</div>
						<div class="zupportly-field-group">
							<label><?php esc_html_e('Attach Image (optional)','zupportly'); ?></label>
							<input type="file" name="customer_image" accept="image/*">
						</div>
					</div>
					<div style="margin-top:24px;">
						<button type="submit" class="button button-primary button-large">
							<span class="dashicons dashicons-tickets-alt" style="margin-top:3px;"></span>
							<?php esc_html_e('Create Ticket','zupportly'); ?>
						</button>
					</div>
				</form>
			</div>
		</div>
	</div>
	<?php
}

/* ------------------------------------------------------------------
   Agent Dashboard
------------------------------------------------------------------ */
function zupportly_agent_dashboard_page() {
	if ( ! zupportly_current_user_is_agent() ) wp_die( esc_html__( 'Access denied.', 'zupportly' ) );

	$is_admin    = current_user_can( 'manage_options' );
	$current_uid = get_current_user_id();
	$all_agents  = zupportly_get_agent_wp_users();
	$status_labels = array('new'=>'New','progress'=>'In Progress','solved'=>'Solved','closed'=>'Closed');

	$base_args = array('post_type'=>'zupportly_ticket','post_status'=>'publish','posts_per_page'=>-1,'fields'=>'ids');
	if (!$is_admin) {
		$base_args['meta_query'] = array('relation'=>'OR',
			array('key'=>'_zupportly_assigned_user_id','value'=>$current_uid,'compare'=>'=','type'=>'NUMERIC'),
			array('key'=>'_zupportly_assigned_user_id','compare'=>'NOT EXISTS'),
			array('key'=>'_zupportly_assigned_user_id','value'=>'0','compare'=>'='),
		);
	}
	$all_ids = get_posts($base_args);
	$counts  = array('new'=>0,'progress'=>0,'solved'=>0,'closed'=>0);
	foreach ($all_ids as $id) { $s = get_post_meta($id,'_zupportly_status',true)?:'new'; if(isset($counts[$s])) $counts[$s]++; }
	$total = count($all_ids);

	$recent = get_posts(array('post_type'=>'zupportly_ticket','post_status'=>'publish','posts_per_page'=>10,'orderby'=>'date','order'=>'DESC') + ($is_admin?array():array('meta_query'=>$base_args['meta_query'])));
	$attn_mq = array('relation'=>'AND',array('key'=>'_zupportly_status','value'=>array('new','progress'),'compare'=>'IN'));
	if (!$is_admin) $attn_mq[] = array('relation'=>'OR',array('key'=>'_zupportly_assigned_user_id','value'=>$current_uid,'compare'=>'=','type'=>'NUMERIC'),array('key'=>'_zupportly_assigned_user_id','compare'=>'NOT EXISTS'));
	$attn = get_posts(array('post_type'=>'zupportly_ticket','post_status'=>'publish','posts_per_page'=>5,'orderby'=>'date','order'=>'ASC','meta_query'=>$attn_mq));

	$display_name = wp_get_current_user()->display_name;
	?>
	<div class="wrap zupportly-settings-wrap">
		<div class="zupportly-page-header">
			<div class="zupportly-header-icon"><span class="dashicons dashicons-chart-bar"></span></div>
			<div class="zupportly-header-text">
				<h1><?php printf(esc_html__('Welcome back, %s 👋','zupportly'),esc_html($display_name)); ?></h1>
				<p><?php echo $is_admin ? esc_html__('Full overview of all support tickets.','zupportly') : esc_html__("Your assigned tickets and queue.",'zupportly'); ?></p>
			</div>
			<div style="margin-left:auto;display:flex;gap:10px;flex-wrap:wrap;">
				<a href="<?php echo esc_url(admin_url('admin.php?page=zupportly-create-ticket')); ?>" class="button button-primary">
					<span class="dashicons dashicons-plus-alt2" style="margin-top:3px;"></span> <?php esc_html_e('Create Ticket','zupportly'); ?>
				</a>
				<a href="<?php echo esc_url(admin_url('edit.php?post_type=zupportly_ticket')); ?>" class="button">
					<?php esc_html_e('All Tickets','zupportly'); ?>
				</a>
			</div>
		</div>

		<div class="zupportly-stats-grid">
			<?php $stats = array(
				array('icon'=>'tickets-alt','cls'=>'zupportly-stat-total','count'=>$total,'label'=>__('Total','zupportly')),
				array('icon'=>'star-filled','cls'=>'zupportly-stat-new','count'=>$counts['new'],'label'=>__('New','zupportly')),
				array('icon'=>'clock','cls'=>'zupportly-stat-progress','count'=>$counts['progress'],'label'=>__('In Progress','zupportly')),
				array('icon'=>'yes-alt','cls'=>'zupportly-stat-solved','count'=>$counts['solved'],'label'=>__('Solved','zupportly')),
				array('icon'=>'lock','cls'=>'zupportly-stat-closed','count'=>$counts['closed'],'label'=>__('Closed','zupportly')),
			);
			foreach ($stats as $s) : ?>
			<div class="zupportly-stat-card <?php echo esc_attr($s['cls']); ?>">
				<div class="zupportly-stat-icon"><span class="dashicons dashicons-<?php echo esc_attr($s['icon']); ?>"></span></div>
				<div class="zupportly-stat-body">
					<span class="zupportly-stat-number"><?php echo esc_html($s['count']); ?></span>
					<span class="zupportly-stat-label"><?php echo esc_html($s['label']); ?></span>
				</div>
			</div>
			<?php endforeach; ?>
		</div>

		<div class="zupportly-dashboard-cols">
			<div class="zupportly-card zupportly-dash-col-main">
				<div class="zupportly-card-header">
					<span class="dashicons dashicons-warning"></span>
					<div><h2><?php esc_html_e('Needs Attention','zupportly'); ?></h2>
					<p><?php esc_html_e('Oldest open & in-progress tickets.','zupportly'); ?></p></div>
				</div>
				<div class="zupportly-card-body" style="padding:0;">
					<?php if (empty($attn)) : ?>
						<div class="zupportly-empty-state"><span class="dashicons dashicons-yes-alt"></span><p><?php esc_html_e('All caught up!','zupportly'); ?></p></div>
					<?php else : ?>
						<table class="zupportly-dash-table">
							<thead><tr>
								<th><?php esc_html_e('Ticket #','zupportly'); ?></th>
								<th><?php esc_html_e('Customer','zupportly'); ?></th>
								<th><?php esc_html_e('Subject','zupportly'); ?></th>
								<th><?php esc_html_e('Agent','zupportly'); ?></th>
								<th><?php esc_html_e('Status','zupportly'); ?></th>
								<th><?php esc_html_e('Date','zupportly'); ?></th>
								<th></th>
							</tr></thead>
							<tbody>
								<?php foreach ($attn as $t) :
									$uid2  = absint(get_post_meta($t->ID,'_zupportly_assigned_user_id',true));
									$aname = '';
									if ($uid2) { $u2=get_userdata($uid2); $aname=$u2?$u2->display_name:''; }
									if (!$aname) $aname=(string)get_post_meta($t->ID,'_zupportly_agent_name',true);
									$tst = get_post_meta($t->ID,'_zupportly_status',true)?:'new';
									?>
									<tr>
										<td><code style="color:#2271b1;font-size:11px;"><?php echo esc_html(get_post_meta($t->ID,'_zupportly_ticket_number',true)); ?></code></td>
										<td><?php echo esc_html(get_post_meta($t->ID,'_zupportly_name',true)); ?></td>
										<td><?php echo esc_html(get_the_title($t->ID)); ?></td>
										<td><?php if ($uid2) echo zupportly_agent_avatar_html($uid2,$aname,20); echo '<span style="margin-left:4px;font-size:12px;">' . esc_html($aname?:__('Unassigned','zupportly')) . '</span>'; ?></td>
										<td><span class="et-status-badge et-status-<?php echo esc_attr($tst); ?>"><?php echo esc_html($status_labels[$tst]??ucfirst($tst)); ?></span></td>
										<td style="font-size:12px;color:#646970;"><?php echo esc_html(get_the_date('M j, Y',$t->ID)); ?></td>
										<td><a href="<?php echo esc_url(get_edit_post_link($t->ID)); ?>" class="zupportly-view-link"><?php esc_html_e('View','zupportly'); ?> &rarr;</a></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>

			<div class="zupportly-dash-col-side">
				<div class="zupportly-card">
					<div class="zupportly-card-header">
						<span class="dashicons dashicons-backup"></span>
						<div><h2><?php esc_html_e('Recent Tickets','zupportly'); ?></h2></div>
					</div>
					<div class="zupportly-card-body" style="padding:0;">
						<?php if (empty($recent)) : ?>
							<div class="zupportly-empty-state"><span class="dashicons dashicons-tickets-alt"></span><p><?php esc_html_e('No tickets yet.','zupportly'); ?></p></div>
						<?php else : ?>
							<ul class="zupportly-recent-list">
								<?php foreach ($recent as $t) :
									$tnr=$t->ID?get_post_meta($t->ID,'_zupportly_ticket_number',true):'';
									$tst=get_post_meta($t->ID,'_zupportly_status',true)?:'new'; ?>
									<li>
										<a href="<?php echo esc_url(get_edit_post_link($t->ID)); ?>">
											<span class="zupportly-recent-nr"><?php echo esc_html($tnr); ?></span>
											<span class="zupportly-recent-title"><?php echo esc_html(get_the_title($t->ID)); ?></span>
										</a>
										<span class="et-status-badge et-status-<?php echo esc_attr($tst); ?> zupportly-recent-badge">
											<?php echo esc_html($status_labels[$tst]??ucfirst($tst)); ?>
										</span>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>
				</div>

				<?php if ($is_admin && !empty($all_agents)) : ?>
				<div class="zupportly-card" style="margin-top:20px;">
					<div class="zupportly-card-header">
						<span class="dashicons dashicons-groups"></span>
						<div><h2><?php esc_html_e('Team Overview','zupportly'); ?></h2></div>
					</div>
					<div class="zupportly-card-body" style="padding:0;">
						<ul class="zupportly-team-list">
							<?php foreach ($all_agents as $ag) :
								$open_count = count(get_posts(array('post_type'=>'zupportly_ticket','post_status'=>'publish','posts_per_page'=>-1,'fields'=>'ids','meta_query'=>array(array('key'=>'_zupportly_assigned_user_id','value'=>$ag->ID,'compare'=>'=','type'=>'NUMERIC'),array('key'=>'_zupportly_status','value'=>array('new','progress'),'compare'=>'IN')))));
								?>
								<li>
									<?php echo zupportly_agent_avatar_html($ag->ID,$ag->display_name,32); ?>
									<span class="zupportly-agent-name"><?php echo esc_html($ag->display_name); ?></span>
									<span class="zupportly-agent-open-count"><?php echo esc_html($open_count); ?> open</span>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
}

/* ------------------------------------------------------------------
   Sanitize agents (settings save)
------------------------------------------------------------------ */
function zupportly_sanitize_agents( $input ) {
	$out = array();
	if (!is_array($input)) return $out;
	foreach ($input as $agent) {
		$name  = isset($agent['name'])  ? sanitize_text_field($agent['name'])  : '';
		$email = isset($agent['email']) ? sanitize_email($agent['email'])      : '';
		if (!$name) continue;
		if ($email && !is_email($email)) continue;
		$out[] = array('name'=>$name,'email'=>$email);
	}
	return $out;
}
