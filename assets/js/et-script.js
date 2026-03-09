jQuery(document).ready(function($) {

	/* ------------------------------------------------------------------
	   Helpers
	------------------------------------------------------------------ */
	function openBubble() {
		var form = $('#et-chat-form');
		form.css('display','block');
		// next frame so CSS transition fires
		requestAnimationFrame(function(){
			requestAnimationFrame(function(){ form.addClass('visible'); });
		});
	}
	function closeBubble() {
		var form = $('#et-chat-form');
		form.removeClass('visible');
		setTimeout(function(){ form.css('display','none'); }, 270);
	}

	/* ------------------------------------------------------------------
	   Chat bubble open / close
	------------------------------------------------------------------ */
	$('#et-chat-bubble').on('click', function() {
		var form = $('#et-chat-form');
		if ( form.hasClass('visible') ) { closeBubble(); } else { openBubble(); }
	});

	// Close button — BOTH direct binding + delegated for safety
	$('#et-bubble-close').on('click', function(e) {
		e.preventDefault(); e.stopPropagation(); closeBubble();
	});
	$(document).on('click', '#et-bubble-close', function(e) {
		e.preventDefault(); e.stopPropagation(); closeBubble();
	});

	/* ------------------------------------------------------------------
	   New ticket form submit
	------------------------------------------------------------------ */
	$('#et-ticket-form').on('submit', function(e) {
		e.preventDefault();
		var btn = $(this).find('button[type="submit"]');
		btn.prop('disabled', true).text('Sending…');
		var formData = new FormData(this);
		$.ajax({
			url: zupportly_ajax.ajax_url,
			type: 'POST',
			data: formData,
			processData: false,
			contentType: false,
			success: function(response) {
				var responseDiv = $('#et-response');
				if (response.success) {
					responseDiv.html(response.data).removeClass('error').addClass('success');
					$('#et-ticket-form')[0].reset();
				} else {
					responseDiv.html(response.data).removeClass('success').addClass('error');
				}
				btn.prop('disabled', false).text('Submit Ticket');
				setTimeout(function() {
					responseDiv.removeClass('success error').html('');
				}, 12000);
			},
			error: function() {
				$('#et-response').html('An error occurred. Please try again.').addClass('error');
				btn.prop('disabled', false).text('Submit Ticket');
			}
		});
	});

	/* ------------------------------------------------------------------
	   Ticket lookup form submit
	------------------------------------------------------------------ */
	$('#et-view-tickets-form').on('submit', function(e) {
		e.preventDefault();
		var btn = $(this).find('button[type="submit"]');
		var orig = btn.html();
		btn.prop('disabled', true).html('<span class="dashicons dashicons-update" style="animation:spin 1s linear infinite;vertical-align:middle;"></span> Searching…');
		$.ajax({
			url: zupportly_ajax.ajax_url,
			type: 'POST',
			data: $(this).serialize(),
			success: function(response) {
				var responseDiv = $('#et-tickets-response');
				if (response.success) {
					responseDiv.html(response.data);
					// Scroll to result
					$('html,body').animate({ scrollTop: responseDiv.offset().top - 60 }, 400);
				} else {
					responseDiv.html(
						'<div class="ztv-error-msg"><span class="dashicons dashicons-warning"></span> ' +
						response.data + '</div>'
					);
				}
				btn.prop('disabled', false).html(orig);
			},
			error: function() {
				$('#et-tickets-response').html('<div class="ztv-error-msg">An error occurred.</div>');
				btn.prop('disabled', false).html(orig);
			}
		});
	});

	/* ------------------------------------------------------------------
	   User reply submit (delegated — form is injected via AJAX)
	------------------------------------------------------------------ */
	$(document).on('submit', '#et-user-reply-form', function(e) {
		e.preventDefault();
		var form    = $(this);
		var btn     = form.find('.ztv-submit-btn');
		var textarea = form.find('#et-user-reply');
		btn.prop('disabled', true);
		var formData = new FormData(this);
		$.ajax({
			url: zupportly_ajax.ajax_url,
			type: 'POST',
			data: formData,
			processData: false,
			contentType: false,
			success: function(response) {
				var responseDiv = $('#et-reply-response');
				if (response.success) {
					responseDiv.html(response.data).removeClass('error').addClass('success');
					textarea.val('');
					$('#et-reply-image').val('');
					// Re-fetch ticket to show new reply
					$('#et-view-tickets-form').submit();
				} else {
					responseDiv.html(response.data).removeClass('success').addClass('error');
				}
				btn.prop('disabled', false);
				setTimeout(function() { responseDiv.removeClass('success error').html(''); }, 5000);
			},
			error: function() {
				$('#et-reply-response').html('An error occurred.').addClass('error');
				btn.prop('disabled', false);
			}
		});
	});

	/* ------------------------------------------------------------------
	   Close ticket button (delegated)
	------------------------------------------------------------------ */
	$(document).on('click', '#et-close-ticket', function(e) {
		e.preventDefault();
		if (!confirm('Are you sure you want to close this ticket?')) return;
		var ticketId = $(this).data('ticket-id');
		$(this).prop('disabled', true);
		$.ajax({
			url: zupportly_ajax.ajax_url,
			type: 'POST',
			data: { action:'zupportly_close_ticket', nonce:zupportly_ajax.nonce, ticket_id:ticketId },
			success: function(response) {
				if (response.success) {
					$('#et-view-tickets-form').submit();
				} else {
					$('#et-reply-response').html(response.data).addClass('error');
				}
			}
		});
	});
});
