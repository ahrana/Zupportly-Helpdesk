jQuery(document).ready(function($) {
	var wrapper   = $('#et-agents-wrapper');
	var addButton = $('#et-add-agent');

	// Sortable agents
	if (wrapper.length) {
		wrapper.sortable({ placeholder:'et-agent-row-placeholder', handle:'.et-drag-handle' });
	}

	function toggleEmptyState() {
		var emptyEl = $('.zupportly-empty-agents');
		if (!emptyEl.length) return;
		wrapper.children('.et-agent-row').length ? emptyEl.hide() : emptyEl.show();
	}

	// Add new agent row
	addButton.on('click', function(e) {
		e.preventDefault();
		var count = wrapper.children('.et-agent-row').length;
		wrapper.append(
			'<div class="et-agent-row">' +
				'<span class="et-drag-handle dashicons dashicons-move" title="Drag to reorder"></span>' +
				'<input type="text"  name="zupportly_agents[' + count + '][name]"  placeholder="Agent Name">' +
				'<input type="email" name="zupportly_agents[' + count + '][email]" placeholder="agent@example.com">' +
				'<button type="button" class="et-remove-agent" title="Remove"><span class="dashicons dashicons-trash"></span></button>' +
			'</div>'
		);
		toggleEmptyState();
		wrapper.children('.et-agent-row').last().find('input[type="text"]').focus();
	});

	// Remove agent row + re-index
	wrapper.on('click', '.et-remove-agent', function(e) {
		e.preventDefault();
		$(this).closest('.et-agent-row').remove();
		wrapper.children('.et-agent-row').each(function(i) {
			$(this).find('input[type="text"]').attr('name',  'zupportly_agents[' + i + '][name]');
			$(this).find('input[type="email"]').attr('name', 'zupportly_agents[' + i + '][email]');
		});
		toggleEmptyState();
	});

	// Live status badge preview
	$('select[name="zupportly_status"]').on('change', function() {
		var val    = $(this).val();
		var labels = { new:'New', progress:'In Progress', solved:'Solved', closed:'Closed' };
		$('#zupportly-status-badge').attr('class', 'et-status-badge et-status-' + val).text(labels[val] || val);
	});

	// Agent picker — highlight selected radio card
	$(document).on('change', '.zt-agent-option input[type="radio"]', function() {
		$('.zt-agent-option').removeClass('zt-agent-selected');
		$(this).closest('.zt-agent-option').addClass('zt-agent-selected');
	});
});
