<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/* ------------------------------------------------------------------
   AJAX: Save / Remove agent avatar
------------------------------------------------------------------ */
add_action( 'wp_ajax_zupportly_save_agent_avatar', function () {
	check_ajax_referer( 'zupportly_admin_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Permission denied.' );
	$user_id = absint( $_POST['user_id'] ?? 0 );
	$url     = esc_url_raw( wp_unslash( $_POST['avatar_url'] ?? '' ) );
	if ( ! $user_id || ! $url ) wp_send_json_error( 'Missing data.' );
	update_user_meta( $user_id, '_zupportly_avatar_url', $url );
	wp_send_json_success( array( 'url' => $url ) );
} );

add_action( 'wp_ajax_zupportly_remove_agent_avatar', function () {
	check_ajax_referer( 'zupportly_admin_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Permission denied.' );
	$user_id = absint( $_POST['user_id'] ?? 0 );
	if ( ! $user_id ) wp_send_json_error( 'Missing data.' );
	delete_user_meta( $user_id, '_zupportly_avatar_url' );
	wp_send_json_success();
} );

/* ------------------------------------------------------------------
   AJAX: Save chat-bubble display name for an agent
------------------------------------------------------------------ */
add_action( 'wp_ajax_zupportly_save_bubble_name', function () {
	check_ajax_referer( 'zupportly_admin_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Permission denied.' );
	$user_id      = absint( $_POST['user_id'] ?? 0 );
	$bubble_name  = sanitize_text_field( wp_unslash( $_POST['bubble_name'] ?? '' ) );
	if ( ! $user_id ) wp_send_json_error( 'Missing user_id.' );
	if ( $bubble_name ) {
		update_user_meta( $user_id, '_zupportly_bubble_name', $bubble_name );
	} else {
		delete_user_meta( $user_id, '_zupportly_bubble_name' );
	}
	wp_send_json_success();
} );

/* ------------------------------------------------------------------
   Helper: get chat-bubble display name for a WP user
   Falls back to WP display_name if not set.
------------------------------------------------------------------ */
function zupportly_get_bubble_name( $user_id ) {
	$custom = (string) get_user_meta( $user_id, '_zupportly_bubble_name', true );
	if ( $custom ) return $custom;
	$u = get_userdata( $user_id );
	return $u ? $u->display_name : '';
}

/* ------------------------------------------------------------------
   Settings page
------------------------------------------------------------------ */
function zupportly_settings_page() {
	// All WP users with ticket_agent role — source of truth for agents
	$agent_users = zupportly_get_agent_wp_users();
	?>
	<div class="wrap zupportly-settings-wrap">

		<!-- Page Header -->
		<div class="zupportly-page-header">
			<div class="zupportly-header-icon"><span class="dashicons dashicons-tickets-alt"></span></div>
			<div class="zupportly-header-text">
				<h1><?php esc_html_e( 'Zupportly Settings', 'zupportly' ); ?></h1>
				<p><?php esc_html_e( 'Configure your support agents and ticket system settings.', 'zupportly' ); ?></p>
			</div>
			<div style="margin-left:auto;">
				<a href="https://wordpress.org/support/plugin/zupportly/reviews/#new-post" target="_blank" rel="noopener" class="zupportly-rate-btn">
					<span class="dashicons dashicons-star-filled"></span>
					<span class="dashicons dashicons-star-filled"></span>
					<span class="dashicons dashicons-star-filled"></span>
					<span class="dashicons dashicons-star-filled"></span>
					<span class="dashicons dashicons-star-filled"></span>
					<?php esc_html_e( 'Rate this Plugin', 'zupportly' ); ?>
				</a>
			</div>
		</div>

		<?php if ( isset( $_GET['settings-updated'] ) && $_GET['settings-updated'] ) : ?>
			<div class="zupportly-notice zupportly-notice-success">
				<span class="dashicons dashicons-yes-alt"></span>
				<strong><?php esc_html_e( 'Settings saved!', 'zupportly' ); ?></strong>
			</div>
		<?php endif; ?>

		<!-- Quick Start Banner -->
		<div class="zupportly-quickstart-banner">
			<div class="zupportly-qs-icon"><span class="dashicons dashicons-lightbulb"></span></div>
			<div class="zupportly-qs-content">
				<strong><?php esc_html_e( 'Quick Start:', 'zupportly' ); ?></strong>
				<?php esc_html_e( 'Go to Users → Add New and set the role to "Ticket Agent". Agents appear below automatically. Then paste this shortcode on any page:', 'zupportly' ); ?>
				<div class="zupportly-shortcode-block">
					<code id="zupportly-shortcode-text">[zupportly_tickets]</code>
					<button type="button" class="zupportly-copy-btn" onclick="zupportlyCopyShortcode()">
						<span class="dashicons dashicons-clipboard" id="zupportly-copy-icon"></span>
						<span id="zupportly-copy-label"><?php esc_html_e( 'Copy', 'zupportly' ); ?></span>
					</button>
				</div>
			</div>
		</div>

		<!-- ============================================================
		     SUPPORT AGENTS CARD
		     Source: WP users with ticket_agent role.
		     Admin can set: Chat Bubble Display Name + Avatar per agent.
		     ============================================================ -->
		<div class="zupportly-card">
			<div class="zupportly-card-header">
				<span class="dashicons dashicons-groups"></span>
				<div>
					<h2><?php esc_html_e( 'Support Agents', 'zupportly' ); ?></h2>
					<p>
						<?php esc_html_e( 'All WordPress users with the "Ticket Agent" role appear here. Set each agent\'s', 'zupportly' ); ?>
						<strong><?php esc_html_e( 'Chat Bubble Display Name', 'zupportly' ); ?></strong>
						<?php esc_html_e( '(e.g. "Billing Dept") and upload an avatar. These are shown to customers in the chat bubble.', 'zupportly' ); ?>
						<a href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>" class="zt-add-agent-link">
							<span class="dashicons dashicons-plus-alt2"></span><?php esc_html_e( 'Add new Ticket Agent user', 'zupportly' ); ?>
						</a>
					</p>
				</div>
			</div>
			<div class="zupportly-card-body" style="padding:0;">
				<?php if ( empty( $agent_users ) ) : ?>
					<div class="zupportly-empty-agents" style="margin:0;border:none;border-radius:0;">
						<span class="dashicons dashicons-admin-users"></span>
						<p><?php esc_html_e( 'No Ticket Agent users found.', 'zupportly' ); ?></p>
						<a href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>" class="button button-primary" style="margin-top:10px;">
							<span class="dashicons dashicons-plus-alt2" style="margin-top:3px;"></span>
							<?php esc_html_e( 'Create first Ticket Agent', 'zupportly' ); ?>
						</a>
					</div>
				<?php else : ?>
					<table class="zt-agents-table">
						<thead>
							<tr>
								<th class="zt-col-agent"><?php esc_html_e( 'Agent', 'zupportly' ); ?></th>
								<th class="zt-col-bubble"><?php esc_html_e( 'Chat Bubble Display Name', 'zupportly' ); ?></th>
								<th class="zt-col-avatar"><?php esc_html_e( 'Avatar', 'zupportly' ); ?></th>
								<th class="zt-col-actions"></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $agent_users as $u ) :
							$avatar_url  = zupportly_get_agent_avatar_url( $u->ID );
							$bubble_name = (string) get_user_meta( $u->ID, '_zupportly_bubble_name', true );
							$initials    = strtoupper( mb_substr( $u->display_name, 0, 1 ) );
							?>
							<tr class="zt-agent-tr" data-user-id="<?php echo esc_attr( $u->ID ); ?>">
								<!-- Agent info -->
								<td class="zt-col-agent">
									<div class="zt-agent-identity">
										<div class="zt-av-wrap">
											<?php if ( $avatar_url ) : ?>
												<img src="<?php echo esc_url( $avatar_url ); ?>" class="zt-av-img" alt="">
											<?php else : ?>
												<div class="zt-av-initials"><?php echo esc_html( $initials ); ?></div>
											<?php endif; ?>
										</div>
										<div>
											<strong class="zt-agent-wp-name"><?php echo esc_html( $u->display_name ); ?></strong>
											<span class="zt-agent-email"><?php echo esc_html( $u->user_email ); ?></span>
										</div>
									</div>
								</td>

								<!-- Editable bubble name -->
								<td class="zt-col-bubble">
									<div class="zt-bubble-name-wrap">
										<input type="text"
											   class="zt-bubble-name-input"
											   data-user-id="<?php echo esc_attr( $u->ID ); ?>"
											   value="<?php echo esc_attr( $bubble_name ); ?>"
											   placeholder="<?php echo esc_attr( $u->display_name ); ?>"
											   title="<?php esc_attr_e( 'Leave blank to use WP display name', 'zupportly' ); ?>">
										<span class="zt-bubble-save-status"></span>
									</div>
									<p class="zt-field-hint"><?php esc_html_e( 'Shown in chat bubble. Leave blank to use WP display name.', 'zupportly' ); ?></p>
								</td>

								<!-- Avatar upload -->
								<td class="zt-col-avatar">
									<div class="zt-av-actions">
										<button type="button" class="button zt-upload-avatar-btn" data-user-id="<?php echo esc_attr( $u->ID ); ?>">
											<span class="dashicons dashicons-format-image"></span>
											<?php echo $avatar_url ? esc_html__( 'Change', 'zupportly' ) : esc_html__( 'Upload', 'zupportly' ); ?>
										</button>
										<?php if ( $avatar_url ) : ?>
										<button type="button" class="button zt-remove-avatar-btn" data-user-id="<?php echo esc_attr( $u->ID ); ?>" title="<?php esc_attr_e( 'Remove avatar', 'zupportly' ); ?>">
											<span class="dashicons dashicons-trash"></span>
										</button>
										<?php endif; ?>
									</div>
								</td>

								<!-- Edit user link -->
								<td class="zt-col-actions">
									<a href="<?php echo esc_url( get_edit_user_link( $u->ID ) ); ?>" class="button" title="<?php esc_attr_e( 'Edit WP user', 'zupportly' ); ?>">
										<span class="dashicons dashicons-edit"></span>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>

		<!-- Ticket View Page URL (uses options.php form) -->
		<form method="post" action="options.php">
			<?php settings_fields( 'zupportly_settings' ); do_settings_sections( 'zupportly_settings' ); ?>
			<div class="zupportly-card">
				<div class="zupportly-card-header">
					<span class="dashicons dashicons-admin-links"></span>
					<div>
						<h2><?php esc_html_e( 'Ticket View Page URL', 'zupportly' ); ?></h2>
						<p><?php esc_html_e( 'The page where customers track their tickets. This URL is included in all email notifications.', 'zupportly' ); ?></p>
					</div>
				</div>
				<div class="zupportly-card-body">
					<div class="zupportly-field-group">
						<label for="zupportly_view_page">
							<span class="dashicons dashicons-admin-site-alt3"></span>
							<?php esc_html_e( 'Frontend Ticket View URL', 'zupportly' ); ?>
						</label>
						<input type="url" id="zupportly_view_page" name="zupportly_view_page"
							   value="<?php echo esc_attr( get_option( 'zupportly_view_page', '' ) ); ?>"
							   placeholder="https://example.com/tickets">
					</div>
				</div>
			</div>
			<div class="zupportly-save-row">
				<?php submit_button( __( 'Save Settings', 'zupportly' ), 'primary', 'submit', false ); ?>
			</div>
		</form>
	</div>

	<script>
	function zupportlyCopyShortcode() {
		var text = document.getElementById('zupportly-shortcode-text').innerText;
		var btn = document.getElementById('zupportly-copy-icon');
		var lbl = document.getElementById('zupportly-copy-label');
		(navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function(){
			btn.className='dashicons dashicons-yes'; lbl.textContent='<?php echo esc_js(__('Copied!','zupportly')); ?>';
			setTimeout(function(){ btn.className='dashicons dashicons-clipboard'; lbl.textContent='<?php echo esc_js(__('Copy','zupportly')); ?>'; },2500);
		}).catch(function(){
			var el=document.createElement('textarea');el.value=text;document.body.appendChild(el);el.select();document.execCommand('copy');document.body.removeChild(el);
			btn.className='dashicons dashicons-yes'; lbl.textContent='<?php echo esc_js(__('Copied!','zupportly')); ?>';
			setTimeout(function(){ btn.className='dashicons dashicons-clipboard'; lbl.textContent='<?php echo esc_js(__('Copy','zupportly')); ?>'; },2500);
		});
	}

	jQuery(document).ready(function($){
		var nonce = '<?php echo esc_js( wp_create_nonce('zupportly_admin_nonce') ); ?>';

		/* ---- Avatar upload ---- */
		$(document).on('click', '.zt-upload-avatar-btn', function(e){
			e.preventDefault();
			var userId = $(this).data('user-id');
			var row    = $(this).closest('.zt-agent-tr');
			var frame  = wp.media({ title:'Select Avatar', button:{text:'Use this image'}, multiple:false, library:{type:'image'} });
			frame.on('select', function(){
				var att = frame.state().get('selection').first().toJSON();
				var url = (att.sizes && att.sizes.thumbnail) ? att.sizes.thumbnail.url : att.url;
				$.post(ajaxurl,{action:'zupportly_save_agent_avatar',nonce:nonce,user_id:userId,avatar_url:url},function(res){
					if(res.success){
						row.find('.zt-av-wrap').html('<img src="'+res.data.url+'" class="zt-av-img" alt="">');
						row.find('.zt-upload-avatar-btn').html('<span class="dashicons dashicons-format-image"></span> <?php echo esc_js(__('Change','zupportly')); ?>');
						if(!row.find('.zt-remove-avatar-btn').length){
							row.find('.zt-av-actions').append('<button type="button" class="button zt-remove-avatar-btn" data-user-id="'+userId+'" title="Remove"><span class="dashicons dashicons-trash"></span></button>');
						}
					}
				});
			});
			frame.open();
		});

		$(document).on('click', '.zt-remove-avatar-btn', function(e){
			e.preventDefault();
			var userId   = $(this).data('user-id');
			var row      = $(this).closest('.zt-agent-tr');
			var initials = row.find('.zt-agent-wp-name').text().charAt(0).toUpperCase();
			$.post(ajaxurl,{action:'zupportly_remove_agent_avatar',nonce:nonce,user_id:userId},function(res){
				if(res.success){
					row.find('.zt-av-wrap').html('<div class="zt-av-initials">'+initials+'</div>');
					row.find('.zt-remove-avatar-btn').remove();
					row.find('.zt-upload-avatar-btn').html('<span class="dashicons dashicons-format-image"></span> <?php echo esc_js(__('Upload','zupportly')); ?>');
				}
			});
		});

		/* ---- Bubble display name — auto-save on blur or Enter ---- */
		var bubbleSaveTimer = null;
		$(document).on('input', '.zt-bubble-name-input', function(){
			var input  = $(this);
			var userId = input.data('user-id');
			var status = input.closest('.zt-bubble-name-wrap').find('.zt-bubble-save-status');
			clearTimeout(bubbleSaveTimer);
			status.text('').removeClass('saved');
			bubbleSaveTimer = setTimeout(function(){
				$.post(ajaxurl,{action:'zupportly_save_bubble_name',nonce:nonce,user_id:userId,bubble_name:input.val()},function(res){
					if(res.success){
						status.text('<?php echo esc_js(__('Saved','zupportly')); ?>').addClass('saved');
						setTimeout(function(){ status.text('').removeClass('saved'); },2000);
					}
				});
			},700);
		});
	});
	</script>
	<?php
}
