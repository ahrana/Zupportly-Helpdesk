<?php
/**
 * Frontend Logic for Zupportly — v4
 * Redesigned customer ticket view with modern chat-style UI.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function zupportly_enqueue_assets() {
	if ( is_admin() ) return;
	wp_enqueue_style( 'dashicons' );
	wp_enqueue_style( 'zupportly-style', ZUPPORTLY_URL . 'assets/css/et-style.css', array(), ZUPPORTLY_VERSION );
	wp_enqueue_script( 'zupportly-script', ZUPPORTLY_URL . 'assets/js/et-script.js', array('jquery'), ZUPPORTLY_VERSION, true );
	wp_localize_script( 'zupportly-script', 'zupportly_ajax', array(
		'ajax_url' => admin_url( 'admin-ajax.php' ),
		'nonce'    => wp_create_nonce( 'zupportly_nonce' ),
	) );
}
add_action( 'wp_enqueue_scripts', 'zupportly_enqueue_assets' );

/* ------------------------------------------------------------------
   Chat bubble (frontend new ticket form)
   Agents = WP users with ticket_agent role.
   Uses bubble_name (custom) or WP display_name.
   Avatar from user meta or colour-initial fallback.
------------------------------------------------------------------ */
function zupportly_output_chat_bubble() {
	// Pull directly from WP users with ticket_agent role — single source of truth
	$agent_wp_users = zupportly_get_agent_wp_users();
	if ( empty( $agent_wp_users ) ) return;

	$colors = array( '#4f46e5', '#0891b2', '#059669', '#d97706', '#9333ea' );
	?>
	<div id="et-chat-bubble" class="et-bubble" title="<?php esc_attr_e( 'Open a ticket!', 'zupportly' ); ?>">
		<span class="dashicons dashicons-format-chat"></span>
	</div>

	<div id="et-chat-form" class="et-form-container" style="display:none;">
		<div class="et-header">
			<!-- Stacked agent avatars -->
			<div class="et-agent-thumbs">
				<?php $offset = 0; foreach ( array_slice( $agent_wp_users, 0, 4 ) as $u ) :
					$av_url      = zupportly_get_agent_avatar_url( $u->ID );
					$bubble_name = zupportly_get_bubble_name( $u->ID );
					if ( $av_url ) : ?>
						<div class="et-thumb" style="right:<?php echo esc_attr( $offset ); ?>px;" title="<?php echo esc_attr( $bubble_name ); ?>">
							<img src="<?php echo esc_url( $av_url ); ?>" alt="<?php echo esc_attr( $bubble_name ); ?>" style="width:100%;height:100%;border-radius:50%;object-fit:cover;">
						</div>
					<?php else :
						$color    = $colors[ crc32( $u->display_name ) % count( $colors ) ];
						$initials = strtoupper( mb_substr( $bubble_name, 0, 1 ) );
						?>
						<div class="et-thumb" style="background:<?php echo esc_attr( $color ); ?>;right:<?php echo esc_attr( $offset ); ?>px;" title="<?php echo esc_attr( $bubble_name ); ?>">
							<?php echo esc_html( $initials ); ?>
						</div>
					<?php endif;
					$offset += 18;
				endforeach; ?>
			</div>

			<!-- Title + online indicator -->
			<div class="et-header-text">
				<h3><?php esc_html_e( 'Support', 'zupportly' ); ?> <span class="et-online-dot" title="Online"></span></h3>
				<span class="et-header-sub"><?php esc_html_e( "We'll reply as soon as possible", 'zupportly' ); ?></span>
			</div>

			<!-- Close button — uses JS delegated listener so it always works -->
			<button type="button" id="et-bubble-close" class="et-close-btn" aria-label="<?php esc_attr_e( 'Close', 'zupportly' ); ?>">&times;</button>
		</div>

		<form id="et-ticket-form" enctype="multipart/form-data">
			<label for="et-name"><?php esc_html_e( 'Your Name', 'zupportly' ); ?></label>
			<input type="text" id="et-name" name="name" required placeholder="<?php esc_attr_e( 'Full name', 'zupportly' ); ?>">

			<label for="et-email"><?php esc_html_e( 'Your Email', 'zupportly' ); ?></label>
			<input type="email" id="et-email" name="email" required placeholder="you@example.com">

			<label for="et-agent"><?php esc_html_e( 'Choose Department / Agent', 'zupportly' ); ?></label>
			<select id="et-agent" name="agent" required>
				<option value=""><?php esc_html_e( 'Select…', 'zupportly' ); ?></option>
				<?php foreach ( $agent_wp_users as $i => $u ) :
					$bubble_name = zupportly_get_bubble_name( $u->ID );
					?>
					<option value="<?php echo esc_attr( $u->ID ); ?>"><?php echo esc_html( $bubble_name ); ?></option>
				<?php endforeach; ?>
			</select>

			<label for="et-message"><?php esc_html_e( 'How can we help?', 'zupportly' ); ?></label>
			<div class="et-textarea-wrapper">
				<textarea id="et-message" name="message" required placeholder="<?php esc_attr_e( 'Describe your issue…', 'zupportly' ); ?>"></textarea>
				<label for="et-image" class="et-upload-icon" title="<?php esc_attr_e( 'Attach image', 'zupportly' ); ?>">
					<span class="dashicons dashicons-camera"></span>
					<input type="file" id="et-image" name="image" accept="image/*" style="display:none;">
				</label>
			</div>
			<?php wp_nonce_field( 'zupportly_nonce', 'nonce' ); ?>
			<input type="hidden" name="action" value="zupportly_send_ticket">
			<button type="submit"><?php esc_html_e( 'Submit Ticket', 'zupportly' ); ?></button>
		</form>
		<div id="et-response"></div>
	</div>
	<?php
}
add_action( 'wp_footer', 'zupportly_output_chat_bubble' );

/* ------------------------------------------------------------------
   AJAX: Create ticket
   agent field = WP user ID of the selected ticket_agent
------------------------------------------------------------------ */
function zupportly_send_ticket() {
	check_ajax_referer( 'zupportly_nonce', 'nonce' );
	$name       = isset($_POST['name'])    ? sanitize_text_field(wp_unslash($_POST['name']))        : '';
	$email      = isset($_POST['email'])   ? sanitize_email(wp_unslash($_POST['email']))            : '';
	$agent_uid  = isset($_POST['agent'])   ? absint($_POST['agent'])                                : 0;
	$message    = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';
	if (!$name||!$email||!$message||!is_email($email)) wp_send_json_error(__('Invalid input.','zupportly'));
	if (!$agent_uid) wp_send_json_error(__('Please select an agent.','zupportly'));
	$agent_user = get_userdata($agent_uid);
	if (!$agent_user||!in_array('ticket_agent',(array)$agent_user->roles,true)) wp_send_json_error(__('Invalid agent selected.','zupportly'));
	$agent_email = $agent_user->user_email;
	$agent_name  = zupportly_get_bubble_name($agent_uid); // use bubble display name
	$image_id = 0;
	if (!empty($_FILES['image']['name'])) {
		require_once ABSPATH.'wp-admin/includes/image.php';
		require_once ABSPATH.'wp-admin/includes/file.php';
		require_once ABSPATH.'wp-admin/includes/media.php';
		$upload = wp_handle_upload($_FILES['image'],array('test_form'=>false));
		if (empty($upload['error'])&&!empty($upload['file'])) {
			$att = array('post_mime_type'=>$upload['type'],'post_title'=>sanitize_file_name($_FILES['image']['name']),'post_content'=>'','post_status'=>'inherit');
			$image_id = wp_insert_attachment($att,$upload['file']);
			if (!is_wp_error($image_id)) wp_update_attachment_metadata($image_id,wp_generate_attachment_metadata($image_id,$upload['file']));
			else $image_id=0;
		}
	}
	$ticket_number = 'ZT-'.strtoupper(wp_generate_password(8,false,false));
	$post_id = wp_insert_post(array('post_type'=>'zupportly_ticket','post_title'=>sprintf(__('Ticket from %s','zupportly'),$name),'post_status'=>'publish'));
	if (is_wp_error($post_id)) wp_send_json_error(__('Failed to save ticket.','zupportly'));
	update_post_meta($post_id,'_zupportly_ticket_number',$ticket_number);
	update_post_meta($post_id,'_zupportly_name',$name);
	update_post_meta($post_id,'_zupportly_email',$email);
	update_post_meta($post_id,'_zupportly_assigned_user_id',$agent_uid);
	update_post_meta($post_id,'_zupportly_agent_name',$agent_name);
	update_post_meta($post_id,'_zupportly_agent_email',$agent_email);
	update_post_meta($post_id,'_zupportly_message',$message);
	update_post_meta($post_id,'_zupportly_status','new');
	update_post_meta($post_id,'_zupportly_replies',array());
	if ($image_id) update_post_meta($post_id,'_zupportly_image_id',$image_id);
	$view_page = esc_url_raw(get_option('zupportly_view_page',''));
	$site_name = get_bloginfo('name');
	$subj = sprintf(__('New Ticket from %1$s (%2$s)','zupportly'),esc_html($name),$ticket_number);
	$body = $site_name."\n\n".__('Ticket Number: ','zupportly').$ticket_number."\n".__('Name: ','zupportly').esc_html($name)."\n".__('Email: ','zupportly').esc_html($email)."\n".__('Message: ','zupportly')."\n".esc_textarea($message)."\n\n";
	if ($image_id){$img=wp_get_attachment_url($image_id);if($img)$body.=__('Attached: ','zupportly').esc_url($img)."\n\n";}
	if ($view_page) $body.=__('View tickets: ','zupportly').esc_url($view_page);
	wp_mail($agent_email,$subj,$body);
	$user_subj = sprintf(__('Your Ticket %s Has Been Submitted','zupportly'),$ticket_number);
	$user_body = $site_name."\n\n".__('Thank you! Your ticket has been received.','zupportly')."\n".__('Ticket Number: ','zupportly').$ticket_number."\n";
	if ($view_page) $user_body.=__('Track your ticket: ','zupportly').esc_url($view_page);
	wp_mail($email,$user_subj,$user_body);
	$success = __('Ticket submitted! Your ticket number is ','zupportly').'<strong>'.esc_html($ticket_number).'</strong>. ';
	if ($view_page) $success.=sprintf(__('<a href="%1$s">Track your ticket →</a>','zupportly'),esc_url($view_page));
	wp_send_json_success($success);
}
add_action('wp_ajax_nopriv_zupportly_send_ticket','zupportly_send_ticket');
add_action('wp_ajax_zupportly_send_ticket','zupportly_send_ticket');

/* ------------------------------------------------------------------
   AJAX: View ticket (redesigned HTML output)
------------------------------------------------------------------ */
function zupportly_view_tickets() {
	$nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
	if (!wp_verify_nonce($nonce,'zupportly_view_nonce')) wp_send_json_error(__('Security check failed.','zupportly'));
	$email         = isset($_POST['email'])         ? sanitize_email(wp_unslash($_POST['email']))              : '';
	$ticket_number = isset($_POST['ticket_number']) ? sanitize_text_field(wp_unslash($_POST['ticket_number'])) : '';
	if (!$email||!is_email($email)||!$ticket_number) wp_send_json_error(__('Invalid email or ticket number.','zupportly'));
	$tickets = get_posts(array('post_type'=>'zupportly_ticket','post_status'=>'publish','posts_per_page'=>1,
		'meta_query'=>array('relation'=>'AND',
			array('key'=>'_zupportly_email','value'=>$email),
			array('key'=>'_zupportly_ticket_number','value'=>$ticket_number),
		)));
	if (empty($tickets)) wp_send_json_error(__('No ticket found for that email and ticket number.','zupportly'));

	$ticket     = $tickets[0];
	$message    = (string)get_post_meta($ticket->ID,'_zupportly_message',true);
	$replies    = (array)get_post_meta($ticket->ID,'_zupportly_replies',true);
	$status     = (string)get_post_meta($ticket->ID,'_zupportly_status',true) ?: 'new';
	$agent_name = (string)get_post_meta($ticket->ID,'_zupportly_agent_name',true);
	$image_id   = absint(get_post_meta($ticket->ID,'_zupportly_image_id',true));
	$date       = get_the_date('M j, Y',$ticket);
	$status_labels = array('new'=>'New','progress'=>'In Progress','solved'=>'Solved','closed'=>'Closed');
	$status_label  = $status_labels[$status] ?? ucfirst($status);

	// Try to get avatar for assigned agent
	$assigned_uid  = absint(get_post_meta($ticket->ID,'_zupportly_assigned_user_id',true));
	$agent_av_url  = $assigned_uid ? zupportly_get_agent_avatar_url($assigned_uid) : '';

	ob_start(); ?>
	<div class="ztv-ticket-wrap">
		<!-- Ticket Header -->
		<div class="ztv-header">
			<div class="ztv-header-top">
				<div>
					<h2 class="ztv-subject"><?php echo esc_html($ticket->post_title); ?></h2>
					<span class="ztv-ticket-id"><?php echo esc_html($ticket_number); ?></span>
				</div>
				<span class="ztv-status-pill ztv-status-<?php echo esc_attr($status); ?>"><?php echo esc_html($status_label); ?></span>
			</div>
			<div class="ztv-meta-bar">
				<span><span class="dashicons dashicons-calendar-alt"></span><?php echo esc_html($date); ?></span>
				<?php if ($agent_name) : ?>
				<span>
					<?php if ($agent_av_url) : ?>
						<img src="<?php echo esc_url($agent_av_url); ?>" class="ztv-agent-av" alt="<?php echo esc_attr($agent_name); ?>">
					<?php else : ?>
						<span class="ztv-agent-initial"><?php echo esc_html(strtoupper(mb_substr($agent_name,0,1))); ?></span>
					<?php endif; ?>
					<?php echo esc_html($agent_name); ?>
				</span>
				<?php endif; ?>
			</div>
		</div>

		<!-- Conversation -->
		<div class="ztv-conversation">
			<!-- Original customer message -->
			<div class="ztv-msg ztv-msg-customer">
				<div class="ztv-msg-av ztv-av-customer">
					<span class="dashicons dashicons-admin-users"></span>
				</div>
				<div class="ztv-msg-body">
					<div class="ztv-msg-author"><?php esc_html_e('You','zupportly'); ?></div>
					<div class="ztv-msg-bubble"><?php echo nl2br(esc_html($message)); ?></div>
					<?php if ($image_id) {
						$url = wp_get_attachment_url($image_id);
						if ($url) echo '<a href="'.esc_url($url).'" target="_blank" class="ztv-attachment"><img src="'.esc_url($url).'" alt=""></a>';
					} ?>
				</div>
			</div>

			<?php foreach ($replies as $reply) :
				$is_agent = isset($reply['author']) && 'agent' === $reply['author'];
				$author   = $is_agent ? (isset($reply['agent_name']) ? $reply['agent_name'] : __('Support','zupportly')) : __('You','zupportly');
				$text     = isset($reply['text']) ? $reply['text'] : (is_string($reply)?$reply:'');
				$rim_id   = isset($reply['image_id']) ? absint($reply['image_id']) : 0;
				$msg_cls  = $is_agent ? 'ztv-msg-agent' : 'ztv-msg-customer';
				?>
				<div class="ztv-msg <?php echo esc_attr($msg_cls); ?>">
					<div class="ztv-msg-av <?php echo $is_agent ? 'ztv-av-agent' : 'ztv-av-customer'; ?>">
						<?php if ($is_agent && $agent_av_url) : ?>
							<img src="<?php echo esc_url($agent_av_url); ?>" alt="<?php echo esc_attr($author); ?>" style="width:100%;height:100%;border-radius:50%;object-fit:cover;">
						<?php elseif ($is_agent) : ?>
							<span class="dashicons dashicons-businessman"></span>
						<?php else : ?>
							<span class="dashicons dashicons-admin-users"></span>
						<?php endif; ?>
					</div>
					<div class="ztv-msg-body">
						<div class="ztv-msg-author"><?php echo esc_html($author); ?></div>
						<div class="ztv-msg-bubble"><?php echo nl2br(esc_html($text)); ?></div>
						<?php if ($rim_id) {
							$rim_url = wp_get_attachment_url($rim_id);
							if ($rim_url) echo '<a href="'.esc_url($rim_url).'" target="_blank" class="ztv-attachment"><img src="'.esc_url($rim_url).'" alt=""></a>';
						} ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>

		<?php if ('closed' !== $status) : ?>
		<!-- Reply form -->
		<div class="ztv-reply-section">
			<form id="et-user-reply-form" data-ticket-id="<?php echo esc_attr($ticket->ID); ?>" enctype="multipart/form-data">
				<div class="ztv-reply-input-wrap">
					<textarea id="et-user-reply" name="user_reply" rows="3" required
						placeholder="<?php esc_attr_e('Write a reply…','zupportly'); ?>"></textarea>
					<div class="ztv-reply-actions">
						<label for="et-reply-image" class="ztv-attach-label" title="<?php esc_attr_e('Attach image','zupportly'); ?>">
							<span class="dashicons dashicons-camera"></span>
							<input type="file" id="et-reply-image" name="reply_image" accept="image/*" style="display:none;">
						</label>
						<button type="submit" class="ztv-submit-btn">
							<span class="dashicons dashicons-arrow-right-alt"></span>
						</button>
					</div>
				</div>
				<?php echo wp_nonce_field('zupportly_user_reply_nonce','nonce',true,false); ?>
				<input type="hidden" name="action" value="zupportly_user_reply">
				<input type="hidden" name="ticket_id" value="<?php echo esc_attr($ticket->ID); ?>">
			</form>
			<div id="et-reply-response"></div>
			<button id="et-close-ticket" class="ztv-close-btn" data-ticket-id="<?php echo esc_attr($ticket->ID); ?>">
				<span class="dashicons dashicons-lock"></span>
				<?php esc_html_e('Close Ticket','zupportly'); ?>
			</button>
		</div>
		<?php else : ?>
		<div class="ztv-closed-notice">
			<span class="dashicons dashicons-lock"></span>
			<?php esc_html_e('This ticket is closed. Open a new ticket if you need further assistance.','zupportly'); ?>
		</div>
		<?php endif; ?>
	</div>
	<?php
	wp_send_json_success(ob_get_clean());
}
add_action('wp_ajax_nopriv_zupportly_view_tickets','zupportly_view_tickets');
add_action('wp_ajax_zupportly_view_tickets','zupportly_view_tickets');

/* ------------------------------------------------------------------
   AJAX: User reply
------------------------------------------------------------------ */
function zupportly_user_reply() {
	$nonce = isset($_POST['nonce'])?sanitize_text_field(wp_unslash($_POST['nonce'])):'';
	if (!wp_verify_nonce($nonce,'zupportly_user_reply_nonce')) wp_send_json_error(__('Security check failed.','zupportly'));
	$ticket_id  = isset($_POST['ticket_id']) ? absint($_POST['ticket_id'])                                    : 0;
	$user_reply = isset($_POST['user_reply'])? sanitize_textarea_field(wp_unslash($_POST['user_reply']))     : '';
	if (!$ticket_id||!$user_reply) wp_send_json_error(__('Invalid ticket or reply.','zupportly'));
	$status = get_post_meta($ticket_id,'_zupportly_status',true);
	if ('closed'===$status) wp_send_json_error(__('This ticket is closed.','zupportly'));
	$image_id=0;
	if (!empty($_FILES['reply_image']['name'])) {
		require_once ABSPATH.'wp-admin/includes/image.php';
		require_once ABSPATH.'wp-admin/includes/file.php';
		require_once ABSPATH.'wp-admin/includes/media.php';
		$upload=wp_handle_upload($_FILES['reply_image'],array('test_form'=>false));
		if (empty($upload['error'])&&!empty($upload['file'])) {
			$att=array('post_mime_type'=>$upload['type'],'post_title'=>sanitize_file_name($_FILES['reply_image']['name']),'post_content'=>'','post_status'=>'inherit');
			$image_id=wp_insert_attachment($att,$upload['file']);
			if (!is_wp_error($image_id)) wp_update_attachment_metadata($image_id,wp_generate_attachment_metadata($image_id,$upload['file']));
			else $image_id=0;
		}
	}
	$replies=array_values((array)get_post_meta($ticket_id,'_zupportly_replies',true));
	$replies[]=array('author'=>'user','text'=>$user_reply,'image_id'=>$image_id);
	update_post_meta($ticket_id,'_zupportly_replies',$replies);
	$agent_email   = (string)get_post_meta($ticket_id,'_zupportly_agent_email',true);
	$ticket_number = (string)get_post_meta($ticket_id,'_zupportly_ticket_number',true);
	$subj = sprintf(__('New Reply to Ticket %s','zupportly'),$ticket_number);
	$body = get_bloginfo('name')."\n\n".sprintf(__('A customer replied to ticket %s:','zupportly'),$ticket_number)."\n\n".esc_textarea($user_reply)."\n\n";
	if ($image_id){$url=wp_get_attachment_url($image_id);if($url)$body.=__('Attached: ','zupportly').esc_url($url)."\n\n";}
	wp_mail($agent_email,$subj,$body);
	wp_send_json_success(__('Reply sent!','zupportly'));
}
add_action('wp_ajax_nopriv_zupportly_user_reply','zupportly_user_reply');
add_action('wp_ajax_zupportly_user_reply','zupportly_user_reply');

/* ------------------------------------------------------------------
   AJAX: Close ticket
------------------------------------------------------------------ */
function zupportly_close_ticket() {
	$nonce = isset($_POST['nonce'])?sanitize_text_field(wp_unslash($_POST['nonce'])):'';
	if (!wp_verify_nonce($nonce,'zupportly_nonce')) wp_send_json_error(__('Security check failed.','zupportly'));
	$ticket_id = isset($_POST['ticket_id'])?absint($_POST['ticket_id']):0;
	if (!$ticket_id) wp_send_json_error(__('Invalid ticket.','zupportly'));
	update_post_meta($ticket_id,'_zupportly_status','closed');
	$agent_email   = (string)get_post_meta($ticket_id,'_zupportly_agent_email',true);
	$ticket_number = (string)get_post_meta($ticket_id,'_zupportly_ticket_number',true);
	wp_mail($agent_email,sprintf(__('Ticket %s Closed by Customer','zupportly'),$ticket_number),
		get_bloginfo('name')."\n\n".sprintf(__('The customer has closed ticket %s.','zupportly'),$ticket_number));
	wp_send_json_success(__('Ticket closed.','zupportly'));
}
add_action('wp_ajax_nopriv_zupportly_close_ticket','zupportly_close_ticket');
add_action('wp_ajax_zupportly_close_ticket','zupportly_close_ticket');

/* ------------------------------------------------------------------
   Shortcode — redesigned lookup form
------------------------------------------------------------------ */
function zupportly_tickets_shortcode() {
	ob_start(); ?>
	<div class="ztv-lookup-wrap">
		<div class="ztv-lookup-card">
			<div class="ztv-lookup-icon"><span class="dashicons dashicons-search"></span></div>
			<h2><?php esc_html_e('Track Your Ticket','zupportly'); ?></h2>
			<p><?php esc_html_e('Enter your email address and ticket number to view your support ticket.','zupportly'); ?></p>
			<form id="et-view-tickets-form" class="ztv-lookup-form">
				<div class="ztv-lookup-fields">
					<div class="ztv-field">
						<label for="et-view-email"><span class="dashicons dashicons-email-alt"></span><?php esc_html_e('Email Address','zupportly'); ?></label>
						<input type="email" id="et-view-email" name="email" required placeholder="your@email.com">
					</div>
					<div class="ztv-field">
						<label for="et-view-ticket-number"><span class="dashicons dashicons-tickets-alt"></span><?php esc_html_e('Ticket Number','zupportly'); ?></label>
						<input type="text" id="et-view-ticket-number" name="ticket_number" required placeholder="ZT-XXXXXXXX">
					</div>
				</div>
				<?php wp_nonce_field('zupportly_view_nonce','nonce'); ?>
				<input type="hidden" name="action" value="zupportly_view_tickets">
				<button type="submit" class="ztv-lookup-btn">
					<span class="dashicons dashicons-search"></span>
					<?php esc_html_e('Find My Ticket','zupportly'); ?>
				</button>
			</form>
		</div>
		<div id="et-tickets-response"></div>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode('zupportly_tickets','zupportly_tickets_shortcode');
