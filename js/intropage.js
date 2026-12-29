/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2004-2025 The Cacti Group                                 |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 |                                                                         |
 | This program is distributed in the hope that it will be useful,         |
 | but WITHOUT ANY WARRANTY; without even the implied warranty of          |
 | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the           |
 | GNU General Public License for more details.                            |
 +-------------------------------------------------------------------------+
 | Cacti: The Complete RRDtool-based Graphing Solution                     |
 +-------------------------------------------------------------------------+
 | This code is designed, written, and maintained by the Cacti Group. See  |
 | about.php and/or the AUTHORS file for specific developer information.   |
 +-------------------------------------------------------------------------+
 | http://www.cacti.net/                                                   |
 +-------------------------------------------------------------------------+
*/

// display/hide detail
var intropage_cards_adapter = null;

// page-level state shared by the functions below; declared so they are not created as implicit globals
var callbackPage, redirectPage, refresh;

$(function() {
	$('.grid_item').css('background-color', $('body').css('background-color'));

	$(window).on('resize', function() {
		resizeGraphsPanel();
		resizeCharts();
	});

	$(window).on('orientationchange', function() {
		resizeGraphsPanel();
		resizeCharts();
	}).trigger('orientationchange');

	callbackPage = urlPath + 'plugins/intropage/intropage.php';
	if (pageName == 'index.php') {
		redirectPage = urlPath + pageName;
	} else {
		redirectPage = urlPath + 'plugins/intropage/intropage.php';
	}

	initPage();
});

function resizeCharts() {
	$('.chart_wrapper:has(svg)').each(function() {
		resizeChart($(this));
	});
}

/* Resize a single rendered chart to its container. Scoped so a per-panel reload
 * does not walk and redraw every chart on the dashboard. */
function resizeChart($wrapper) {
	var chart = $wrapper.attr('id');

	if (panels[chart] == undefined || !$wrapper.find('svg').length) {
		return;
	}

	var windWidth  = $(window).width() - 34;
	var panelWidth = $wrapper.closest('.panel_wrapper').width() - 34;
	var width = Math.min(windWidth, panelWidth);

	// Keep the server-sized chart height. .panel_wrapper also holds the card
	// header and body padding, so deriving the height from it oversizes the
	// chart, overflows .ccCardBody and turns it into a nested scroller that
	// swallows mouse-wheel scrolling of the page.
	var height = $wrapper.height();

	panels[chart].resize({ width: width, height: height });
}

function resizeGraphsPanel() {
	$('img.intrograph').each(function() {
		var graphWidth = $(this).width();
		var panel      = $(this).closest('.grid_item');
		var panelWidth = panel.width();
		var quarter    = Number.parseInt(($('#main').width() / 4) - 10);
		var third      = Number.parseInt(($('#main').width() / 3) - 10);

		//console.log('Graph:'+graphWidth+', Panel:'+panelWidth+', Quarter:'+quarter+', Third:'+third);
		if (graphWidth > panelWidth) {
			if (panel.hasClass('quarter-panel')) {
				panel.removeClass('quarter-panel').addClass('third-panel');
			} else if (panel.hasClass('third-panel')) {
				panel.removeClass('third-panel').addClass('half-panel');
			}
		} else if (panel.hasClass('half-panel')) {
			if (graphWidth < third) {
				panel.removeClass('half-panel').addClass('third-panel');
			}

			if (graphWidth < quarter) {
				panel.removeClass('third-panel').addClass('quarter-panel');
			}
		} else if (panel.hasClass('third-panel')) {
			if (graphWidth < quarter) {
				panel.removeClass('third-panel').addClass('quarter-panel');
			}
		}
	});
}

function setupHidden() {
	$('.grid_item').each(function(i) {
		var item = $(this);
		var item_clone = item.clone();
		item.data('clone', item_clone);
		var position = item.position();
		item_clone.css({ left: position.left, top: position.top, visibility: 'hidden' }).attr('data-pos', i+1);
		$('#cloned-slides').append(item_clone);
	});
}

function addPanel() {
	var panel = $('#intropage_addpanel').val();

	if (!panel || panel == '0') {
		return;
	}

	intropage_add_panel_value(panel, null);
}

// Add a panel by its menu or palette value, in place when possible. before is
// the card to place it in front of (a palette drop), or null to append it.
function intropage_add_panel_value(panel, before) {
	intropage_add_panel_card(panel, before).catch(function(error) {
		// Once the add request was sent, reload instead of adding again: a
		// lost or unreadable reply may follow an add that committed.
		if (error && error.sent) {
			intropage_reload_dashboard();
		} else {
			addPanelFull(panel);
		}
	});
}

// Reload the whole dashboard page, the fallback once a panel was added or
// removed but the page could not be brought up to date in place.
function intropage_reload_dashboard() {
	var url = redirectPage + '?dashboard_id=' + dashboard_id;

	if (typeof loadUrl === 'function') {
		loadUrl({ url: url });
	} else {
		loadPageNoHeader(url + '&header=false');
	}
}

// Add a panel with a full dashboard reload: the fallback when the panel
// cannot be appended in place.
function addPanelFull(panel) {
	var post = {
		header: 'false',
		dashboard_id: dashboard_id,
		__csrf_magic: csrfMagicToken,
		intropage_addpanel: panel
	};

	if (typeof postUrl == 'function') {
		postUrl({ url: redirectPage }, post);
	} else {
		$.post(redirectPage, post).done(function(data) {
			$('#main').html(data);
			applySkin();
			initPage();
		});
	}
}

// Parse the JSON reply of an intropage action, rejecting anything else (for
// example a login page after the session expired).
function intropage_parse_reply(data) {
	var reply = (typeof data === 'string') ? JSON.parse(data) : data;

	if (!reply || reply.success !== true) {
		throw new Error('intropage action failed');
	}

	return reply;
}

// Add a panel without reloading the dashboard: the server adds it and returns
// only the new card, which is appended last and bound to the Card API; then
// only that panel loads, and the filter bar and the Panels menu refresh. The
// promise rejects when any step fails; error.sent tells the caller whether
// the add request went out, after which the outcome is unknown (the response
// may be lost after the add committed) and the panel must never be added
// again. An empty dashboard (welcome text) always takes the full path.
function intropage_add_panel_card(panel, before) {
	var grid = $('#panel_container');

	if (!window.CactiCards || !intropage_cards_adapter || !grid.length || !grid.find('li.grid_item').length) {
		return Promise.reject(new Error('in-place add unavailable'));
	}

	var url = urlPath + 'plugins/intropage/intropage.php';

	return Promise.resolve($.post(url, {
		header: 'false',
		intropage_action: 'addpanelcard',
		intropage_addpanel: panel,
		dashboard_id: dashboard_id,
		__csrf_magic: csrfMagicToken
	})).then(function(data) {
		var reply = intropage_parse_reply(data);
		var card  = $($.parseHTML(String(reply.html).trim())).filter('li.grid_item');

		if (!card.length) {
			throw new Error('no card returned');
		}

		if (!$('#panel_' + reply.id).length) {
			card.css('background-color', $('body').css('background-color'));
			grid.append(card);

			// A panel dropped from the palette goes where it was dropped.
			if (before && before.parentNode === grid[0]) {
				grid[0].insertBefore(card[0], before);
			}

			CactiCards.bindCard(grid[0], intropage_cards_adapter, card[0]);
			intropage_init_edge_resize();

			// Persist the order with the new card last, as the Card API's own
			// add path does.
			intropage_cards_adapter.onLayoutChange(CactiCards.serialize(grid[0], intropage_cards_adapter));
		}

		reload_panel(reply.id, false, false);

		return Promise.all([intropage_refresh_filterbar(), intropage_refresh_addpanel_select(), intropage_refresh_palette()]);
	}).catch(function(error) {
		error = (error instanceof Error) ? error : new Error('add failed');
		error.sent = true;

		throw error;
	});
}

// Replace the dashboard's filter area with the current one from the server,
// so a filter appears or disappears with the panels that declare it, and
// re-initialize only that area.
function intropage_refresh_filterbar() {
	var url = urlPath + 'plugins/intropage/intropage.php?header=false&intropage_action=filterbar&dashboard_id=' + dashboard_id;

	return Promise.resolve($.get(url)).then(function(data) {
		var bar = $($.parseHTML(String(data).trim())).filter('#intropage_filterbar');

		if (!bar.length || !$('#intropage_filterbar').length) {
			throw new Error('no filter bar returned');
		}

		$('#intropage_filterbar').replaceWith(bar);

		intropage_init_filters();

		// Core builds the select2-multi-count control in applySkin(); it skips
		// controls that are already initialized.
		if (typeof applySkin === 'function') {
			applySkin();
		}
	});
}

// Replace the "Panels ..." menu with the current one from the server, so a
// panel on the dashboard is no longer offered and a removed one is again.
function intropage_refresh_addpanel_select() {
	var url = urlPath + 'plugins/intropage/intropage.php?header=false&intropage_action=addpanelselect&dashboard_id=' + dashboard_id;

	return Promise.resolve($.get(url)).then(function(data) {
		var select = $($.parseHTML(String(data).trim())).filter('select#intropage_addpanel');
		var old    = $('#intropage_addpanel');

		if (!select.length || !old.length) {
			throw new Error('no panel menu returned');
		}

		if (old.data('select2')) {
			old.select2('destroy');
		} else if (typeof old.selectmenu === 'function' && old.selectmenu('instance')) {
			old.selectmenu('destroy');
		}

		old.replaceWith(select);

		$('#intropage_addpanel').off('change').on('change', function() {
			addPanel();
		});

		if (typeof applySkin === 'function') {
			applySkin();
		}
	});
}

// Replace the panel palette's list with the current one from the server, so
// a panel on the dashboard is no longer offered and a removed one is again.
// The drawer stays open or closed and keeps its search.
function intropage_refresh_palette() {
	var old = $('#intropage_palette');

	if (!old.length) {
		return Promise.resolve();
	}

	var url = urlPath + 'plugins/intropage/intropage.php?header=false&intropage_action=palette&dashboard_id=' + dashboard_id;

	return Promise.resolve($.get(url)).then(function(data) {
		var palette = $($.parseHTML(String(data).trim())).filter('#intropage_palette');

		if (!palette.length) {
			throw new Error('no palette returned');
		}

		var search  = $('#intropage_palette_search').val() || '';
		var focused = $.contains(old[0], document.activeElement);

		palette.prop('hidden', old.prop('hidden'));
		palette.css({ 'background-color': old.css('background-color'), top: old.css('top') });
		old.replaceWith(palette);

		$('#intropage_palette_search').val(search);
		intropage_filter_palette(search);

		// the added panel's button is gone; keep the keyboard in the drawer
		if (focused && !palette.prop('hidden')) {
			$('#intropage_palette_search').trigger('focus');
		}
	});
}

// Open or close the panel palette; open (true/false) or toggle when omitted.
function intropage_toggle_palette(open) {
	var palette = $('#intropage_palette');

	if (open === undefined) {
		open = palette.prop('hidden');
	}

	// Cacti's fixed page header and breadcrumb bar stack above the page
	// content, so the drawer starts below them rather than under them.
	var top = 0;

	$('.cactiPageHead, .breadCrumbBar').each(function() {
		top = Math.max(top, this.getBoundingClientRect().bottom);
	});

	palette.css({ 'background-color': $('body').css('background-color'), top: top + 'px' });
	palette.prop('hidden', !open);
	$('#intropage_palette_open').attr('aria-expanded', open ? 'true' : 'false');

	if (open) {
		$('#intropage_palette_search').trigger('focus');
	} else {
		$('#intropage_palette_open').trigger('focus');
	}
}

// Show only the palette panels whose name, description or category holds the
// search text, hide categories left empty and say so when nothing matches.
function intropage_filter_palette(text) {
	var term  = String(text || '').trim().toLowerCase();
	var shown = 0;

	$('#intropage_palette .intropage_palette_group').each(function() {
		var group   = $(this);
		var visible = 0;

		group.find('.intropage_palette_item').each(function() {
			var match = term === '' || String($(this).attr('data-search') || '').indexOf(term) !== -1;

			$(this).prop('hidden', !match);
			visible += match ? 1 : 0;
		});

		group.prop('hidden', visible === 0);
		shown += visible;
	});

	$('#intropage_palette .intropage_palette_empty').prop('hidden', shown > 0);
}

// The palette value of the panel being dragged onto the dashboard, or null.
var intropage_palette_drag = null;

// Wire the panel palette once per page: the toolbar button and Escape open
// and close it, the search box filters it, and each panel (a button, so
// Enter works too) adds itself on click or when dropped onto the dashboard.
function intropage_init_palette() {
	$(document).off('.intropagePalette')
	.on('click.intropagePalette', '#intropage_palette_open', function(event) {
		event.preventDefault();
		intropage_toggle_palette();
	}).on('click.intropagePalette', '.intropage_palette_close', function() {
		intropage_toggle_palette(false);
	}).on('keydown.intropagePalette', function(event) {
		if (event.key === 'Escape' && $('#intropage_palette').is(':visible')) {
			intropage_toggle_palette(false);
		}
	}).on('input.intropagePalette', '#intropage_palette_search', function() {
		intropage_filter_palette($(this).val());
	}).on('click.intropagePalette', '.intropage_palette_item', function() {
		intropage_add_panel_value(String($(this).attr('data-panel')), null);
	}).on('dragstart.intropagePalette', '.intropage_palette_item', function(event) {
		intropage_palette_drag = String($(this).attr('data-panel'));

		event.originalEvent.dataTransfer.effectAllowed = 'copy';
		event.originalEvent.dataTransfer.setData('text/plain', intropage_palette_drag);

		$('#main_container').addClass('intropage_drop_target');
	}).on('dragend.intropagePalette', '.intropage_palette_item', function() {
		intropage_palette_drag = null;

		$('#main_container').removeClass('intropage_drop_target');
	}).on('dragover.intropagePalette', '#main_container', function(event) {
		if (intropage_palette_drag !== null) {
			event.preventDefault();
			event.originalEvent.dataTransfer.dropEffect = 'copy';
		}
	}).on('drop.intropagePalette', '#main_container', function(event) {
		if (intropage_palette_drag === null) {
			return;
		}

		var panel  = intropage_palette_drag;
		var before = $(event.target).closest('#panel_container > li.grid_item')[0] || null;

		event.preventDefault();
		intropage_palette_drag = null;

		$('#main_container').removeClass('intropage_drop_target');

		intropage_add_panel_value(panel, before);
	});
}

// Navigate to a page with a POST so the request carries Cacti's CSRF token;
// a plain link or document.location is a GET and cannot change settings.
function intropage_post_navigate(url, fields) {
	var form = $('<form method="post"></form>').attr('action', url);

	fields.__csrf_magic = csrfMagicToken;

	$.each(fields, function(name, value) {
		$('<input type="hidden"/>').attr('name', name).val(value).appendTo(form);
	});

	form.appendTo('body');
	form.get(0).submit();
}

function actionPanel() {
	var option = $('#intropage_action').val();

	if (option == 'loginopt_tab') {
		intropage_post_navigate(urlPath + 'plugins/intropage/intropage.php', { dashboard_id: dashboard_id, intropage_action: option });
	} else if (option == 'loginopt_console') {
		intropage_post_navigate(urlPath + 'index.php', { dashboard_id: dashboard_id, intropage_action: option });
	} else {
		var post = {
			header: 'false',
			dashboard_id: dashboard_id,
			__csrf_magic: csrfMagicToken,
			intropage_action: option
		};

		if (typeof postUrl == 'function') {
			postUrl({ url: redirectPage }, post);
		} else {
			$.post(redirectPage, post).done(function(data) {
				$('#main').html(data);
				applySkin();
				initPage();
			});
		}
	}
}

function timeSpan() {
	var option = $('#intropage_action_timespan').val();

	if (option == 'loginopt_tab') {
		intropage_post_navigate(urlPath + 'plugins/intropage/intropage.php', { dashboard_id: dashboard_id, intropage_action_timespan: option });
	} else if (option == 'loginopt_console') {
		intropage_post_navigate(urlPath + 'index.php', { dashboard_id: dashboard_id, intropage_action_timespan: option });
	} else {
		var post = {
			header: 'false',
			dashboard_id: dashboard_id,
			__csrf_magic: csrfMagicToken,
			intropage_action_timespan: option
		};

		if (typeof postUrl == 'function') {
			postUrl({ url: redirectPage }, post);
		} else {
			$.post(redirectPage, post).done(function(data) {
				$('#main').html(data);
				applySkin();
				initPage();
			});
		}
	}
}

// Run a toolbar button's action (savefilters, setdefault) for this dashboard;
// the button briefly confirms the result. Save waits for a filter change still
// being sent, so it stores the latest selection.
function intropage_button_action(button, action) {
	var label = button.data('label') || button.val();

	function restore() {
		button.val(label);
	}

	button.data('label', label).val(label).prop('disabled', true);

	$.when(action === 'savefilters' ? intropage_filter_saving : null).always(function() {
		$.post(urlPath + 'plugins/intropage/intropage.php', {
			header: 'false',
			intropage_action: action,
			dashboard_id: dashboard_id,
			__csrf_magic: csrfMagicToken
		}).done(function(data) {
			var reply;

			try {
				reply = intropage_parse_reply(data);
			} catch (error) {
				reply = null;
			}

			button.val(reply ? intropage_text_saved : intropage_text_not_saved);
		}).fail(function() {
			button.val(intropage_text_not_saved);
		}).always(function() {
			// re-enable at once and also restore the label when the pointer
			// leaves, since a dashboard refresh clears pending timeouts
			button.prop('disabled', false).one('mouseleave', restore);
			setTimeout(restore, 2000);
		});
	});
}

function load_dashboard(id) {
	var url = redirectPage + '?dashboard_id=' + id;

	if (typeof loadUrl === 'function') {
		loadUrl({ url: url });
	} else {
		url += '&header=false';
		loadPageNoHeader(url);
	}
}

function reload_page() {
	// a full reload would discard unsaved edits in the settings dialog
	if (fullPage && $('#intropage_settings_dialog').length) {
		return;
	}

	clearAllTimeouts();

	if (fullPage) {
		load_dashboard(dashboard_id);
	} else {
		reload_all();
	}
}

function setPageRefresh() {
	if (intropage_autorefresh > 0) {
		refresh = setInterval(reload_page, intropage_autorefresh*1000);
	} else if (intropage_autorefresh == -1) {
		pollerRefresh = setTimeout(function() {
			refresh = setInterval(testPoller, 10000);
		}, 30000);
	}
}

// Shift an open select2 dropdown left so it stays within the viewport. Cacti
// core enables dropdownAutoWidth, so a narrow right-aligned control can open a
// wider dropdown that overflows the right edge; select2 never flips it
// horizontally, so correct it here. The body-attached dropdown wrapper carries
// 'select2-container--open' but has the control's 'select2' class removed, so
// ':not(.select2)' avoids measuring the narrow on-screen control by mistake.
// The overflow widens the page and focusing the search box then scrolls it, so
// the right edge is measured in page coordinates against the scroll position
// the page had when the menu opened, and the dropdown is corrected again
// whenever select2 re-anchors it to the control.
var intropage_dropdown_origin = 0;

function intropage_reposition_dropdown() {
	var $dropdown = $('.select2-container--open:not(.select2)');

	if ($dropdown.length === 0) {
		return;
	}

	var right = $dropdown[0].getBoundingClientRect().right + window.pageXOffset;
	var overflow = right - (intropage_dropdown_origin + document.documentElement.clientWidth);

	if (overflow > 0) {
		var left = Number.parseFloat($dropdown.css('left')) || 0;
		$dropdown.css('left', Math.max(0, left - overflow - 8) + 'px');
	}
}

function initPage() {
	$('#intropage_dashboard').off().on('change', function() {
		clearAllTimeouts();
		load_dashboard($(this).val());
	});

	$('#intropage_set_default').off().on('click', function() {
		intropage_button_action($(this), 'setdefault');
	});

	$('#intropage_settings').off().on('click', function(event) {
		event.preventDefault();
		intropage_open_settings();
	});

	// the Save button is part of the filter bar, which is redrawn in place
	$(document).off('click.intropageSave').on('click.intropageSave', '#intropage_save_filters', function() {
		intropage_button_action($(this), 'savefilters');
	});

	$('#intropage_addpanel').off().on('change', function() {
		addPanel();
	});

	$('#intropage_action').off().on('change', function() {
		actionPanel();
	});

	$('#intropage_action_timespan').off().on('change', function() {
		timeSpan();
	});

	// select2 only repositions its dropdown vertically, so a right-aligned
	// toolbar menu can render off the right edge of the viewport. Nudge it
	// back on-screen whenever one of the intropage menus opens.
	$(document).off('select2:open.intropage').on('select2:open.intropage',
		'#intropage_addpanel, #intropage_action, #intropage_action_timespan',
		function() {
			intropage_dropdown_origin = window.pageXOffset;
			setTimeout(intropage_reposition_dropdown, 0);

			$(window).off('.intropageDropdown').on('scroll.intropageDropdown resize.intropageDropdown', function() {
				setTimeout(intropage_reposition_dropdown, 0);
			});
		}
	).off('select2:close.intropage').on('select2:close.intropage',
		'#intropage_addpanel, #intropage_action, #intropage_action_timespan',
		function() {
			$(window).off('.intropageDropdown');
		}
	);

	setPageRefresh();

	intropage_init_filters();

	intropage_init_palette();

	$('.article').hide();

	$('.quarter-panel').css('width', intropage_panel_quarter_width);
	$('.third-panel').css('width', intropage_panel_third_width);
	$('.half-panel').css('width', intropage_panel_half_width);

	// Shared card chrome (js/cards.js) drives reorder + per-card
	// tools; the adapter maps those to intropage's existing endpoints.
	var panelGrid = document.getElementById('panel_container');

	if (panelGrid && window.CactiCards) {
		intropage_cards_adapter = {
			cardSelector: '.grid_item',
			idAttr: 'id',

			onLayoutChange: function(state) {
				$.post(redirectPage, {
					'intropage_action': 'order',
					'dashboard_id': dashboard_id,
					'xdata': state.order,
					__csrf_magic: csrfMagicToken
				});

				resizeGraphsPanel();
				resizeCharts();
			},

			onRefresh: function(id, card) {
				// Throttle rapid reloads: each forces an update whose collector can be expensive.
				var now = new Date().getTime();
				if ($(card).data('ccLastReload') + 1000 > now) {
					return;
				}
				$(card).data('ccLastReload', now);

				var panel_id = String(id).split('_').pop();

				$(card).find('.reload_panel_now i').addClass('fa-spin');

				reload_panel(panel_id, true, false);

				if (window.Pace) {
					Pace.stop();
				}
			},

			onRemoveCard: function(id) {
				var panel_id = String(id).split('_').pop();
				var drop = {
					header: 'false',
					intropage_action: 'droppanel',
					panel_id: panel_id,
					dashboard_id: dashboard_id,
					__csrf_magic: csrfMagicToken
				};

				// The Card API removes the card once the drop is confirmed; then
				// refresh the Panels menu and the filter bar (a filter disappears
				// with the last panel declaring it), else reload the page.
				var request = Promise.resolve($.post(redirectPage, drop));

				request.then(function() {
					return Promise.all([intropage_refresh_addpanel_select(), intropage_refresh_filterbar(), intropage_refresh_palette()]);
				}).then(function() {
					resizeGraphsPanel();
					resizeCharts();
				}).catch(function() {
					intropage_reload_dashboard();
				});

				return request;
			},

			onResize: intropage_card_resize,

			maximize: function(id) {
				intropage_open_details(String(id).split('_').pop());
			}
		};

		CactiCards.init(panelGrid, intropage_cards_adapter);

		intropage_init_edge_resize();
	}

	// enable/disable move panel/copy text
	$('#switch_copytext').off('click').on('click', function() {
		if (!intropage_drag) {
			$('#panel_container').removeClass('ccNoDrag');
			$('#switch_copytext').attr('title', intropage_text_panel_disable);
			$('.grid_item').css('cursor','move');
			intropage_drag = true;
		} else {
			$('#panel_container').addClass('ccNoDrag');
			$('#switch_copytext').attr('title', intropage_text_panel_enable);
			$('.grid_item').css('cursor','default');
			intropage_drag = false;
		}
	});

	// display/hide red/yellow/green square notifications
	$('#switch_square').off('click').on('click', function() {
		if (intropage_square) {
			intropage_square = false;
			$('.inpa_sq').css('display','none');
			$('#switch_square').attr('title', intropage_text_square_disable);
		} else {
			intropage_square = true;
			$('.inpa_sq').css('display','inline-block');
			$('#switch_square').attr('title', intropage_text_square_enable);
		}
	});

	// Get the dropdowns the correct height
	$('#intropage_addpanel-menu, #intropage_action-menu').css('max-height', '350px');

	// Reload, height (grow/shrink) and remove are driven by the shared card
	// chrome's per-card tools (see the CactiCards.init adapter above).

	$('body').on('click','.bus_graph', function(event) {
		event.preventDefault();

		var id   = $(this).attr('bus_id');
		var data = '<img src="' + urlPath + 'graph_image.php?disable_cache=true&graph_width=450&local_graph_id=' + id + '" />';

		$('#overlay').dialog({
			modal: true,
			autoOpen: true,
			buttons: [{
				text: intropage_text_close,
				click: function() {
					$(this).dialog('destroy');
					$('#overlay_detail').empty();
				},
				icon: 'ui-icon-heart'
			}],
			width: 750,
			height: 550,
			maxHeight: 850,
			resizable: true,
			title: 'Bussiest graph',
		});

		$('#overlay_detail').html(data);
	});

	reload_all();
	setupHidden();
	resizeGraphsPanel();
	resizeCharts();
	applySkin();

	$(window).trigger('resize');
}

// The value of a dashboard filter multi-select: the selected numbers in
// ascending order, comma separated, or -1 (no filter) when none or the "All"
// option (-1) is selected.
function intropage_filter_value(filter) {
	var values = ($(filter).val() || []).map(function(value) {
		return Number.parseInt(value, 10);
	}).filter(function(value) {
		return !Number.isNaN(value);
	}).sort(function(a, b) {
		return a - b;
	});

	return (values.length && values.indexOf(-1) === -1) ? values.join(',') : '-1';
}

// Apply the "All" option rules to a filter selection: picking All (-1)
// clears every other option, picking any other option clears All, and an
// empty selection becomes All. previous and current are arrays of strings.
function intropage_filter_normalize(previous, current) {
	var added = current.filter(function(value) {
		return previous.indexOf(value) === -1;
	});

	if (added.indexOf('-1') !== -1) {
		return ['-1'];
	}

	var rest = current.filter(function(value) {
		return value !== '-1';
	});

	return rest.length ? rest : ['-1'];
}

// Wire the dashboard filters (e.g. select#intropage_filter_site) and save the
// selection once per change, without a Save button:
// - select2-multi-count: Cacti core's applySkin() builds the "N Selected"
//   select2; enforce the All rules on select2:select/unselect and save when
//   the dropdown closes with a changed selection.
// - multiselect: jQuery UI MultiSelect without its header; enforce the rules
//   after each click and save on close.
// - otherwise the native multiple select; enforce and save on change.
function intropage_init_filters() {
	$('select.intropage_filter').each(function() {
		var filter   = $(this);
		var saved    = intropage_filter_value(filter);
		var previous = filter.val() || [];

		function apply() {
			var value = intropage_filter_value(filter);

			if (value !== saved) {
				saved = value;
				intropage_save_filter(String(filter.data('filter')), value);
			}
		}

		filter.off('.intropageFilter');

		if (filter.hasClass('select2-multi-count') && typeof $.fn.select2 === 'function') {
			filter.on('select2:select.intropageFilter', function(event) {
				var instance = filter.data('select2');

				if (!instance) {
					return;
				}

				// Unselect through select2's own event bus so the open dropdown's
				// checkboxes redraw along with the selection.
				if (String(event.params.data.id) === '-1') {
					filter.find('option:selected').not('[value="-1"]').each(function() {
						instance.trigger('unselect', { data: { id: this.value, text: this.text, element: this } });
					});
				} else {
					var all = filter.find('option[value="-1"]:selected');

					if (all.length) {
						instance.trigger('unselect', { data: { id: '-1', text: all.text(), element: all[0] } });
					}
				}

				if (instance.results && instance.results.setClasses) {
					instance.results.setClasses();
				}
			}).on('select2:unselect.intropageFilter', function() {
				var instance = filter.data('select2');
				var all      = filter.find('option[value="-1"]');

				if (instance && all.length && filter.find('option:selected').length === 0) {
					instance.trigger('select', { data: { id: '-1', text: all.text(), element: all[0] } });
				}

				if (instance && instance.results && instance.results.setClasses) {
					instance.results.setClasses();
				}
			}).on('select2:close.intropageFilter', function() {
				// Defer past select2's own close teardown.
				setTimeout(apply, 0);
			});
		} else if (filter.hasClass('multiselect') && typeof $.fn.multiselect === 'function') {
			filter.multiselect({
				noneSelectedText: filter.data('noneText'),
				selectedText: filter.data('selectedText'),
				selectedList: 2,
				header: false,
				height: 'auto',
				click: function() {
					// The widget updates the select after this callback returns.
					setTimeout(function() {
						var current    = filter.val() || [];
						var normalized = intropage_filter_normalize(previous, current);

						if (normalized.join(',') !== current.join(',')) {
							filter.val(normalized);
							filter.multiselect('refresh');
						}

						previous = normalized;
					}, 0);
				},
				close: apply
			});
		} else {
			filter.on('change.intropageFilter', function() {
				var normalized = intropage_filter_normalize(previous, filter.val() || []);

				filter.val(normalized);
				previous = normalized;

				apply();
			});
		}
	});
}

// the filter change being sent, which Save waits for
var intropage_filter_saving = null;

// Save a dashboard filter value, then reload the panels on this dashboard that
// declare the filter so they render for the new selection. A filter whose
// options follow this one (the Device list follows the Site) is refreshed
// from the server, and the panels declaring it reload as well, since a device
// outside the new site no longer applies.
function intropage_save_filter(name, value) {
	var url = urlPath + 'plugins/intropage/intropage.php';

	intropage_filter_saving = $.post(url, {
		header: 'false',
		intropage_action: 'filter',
		dashboard_id: dashboard_id,
		name: name,
		value: value,
		__csrf_magic: csrfMagicToken
	}).done(function(data) {
		var reply;

		try {
			reply = intropage_parse_reply(data);
		} catch (error) {
			reply = null;
		}

		// A refused value (e.g. a device the user may not view) was not saved:
		// show the saved selection again and leave the panels as they are.
		if (!reply) {
			intropage_refresh_filterbar().catch(function() {
				intropage_reload_dashboard();
			});

			return;
		}

		var names = [name];

		$('select.intropage_filter').each(function() {
			if (String($(this).data('depends') || '') === name) {
				names.push(String($(this).data('filter')));
			}
		});

		if (names.length > 1) {
			intropage_refresh_filterbar().catch(function() {
				intropage_reload_dashboard();
			});
		}

		$('#panel_container li.grid_item').filter(function() {
			var declared = String($(this).attr('data-filters') || '').split(',');

			return names.some(function(filter) {
				return declared.indexOf(filter) !== -1;
			});
		}).each(function() {
			var panel_id = $(this).attr('id').split('_').pop();

			$(this).find('.reload_panel_now i').addClass('fa-spin');

			reload_panel(panel_id, true, false);
		});
	}).fail(function(data) {
		getPresentHTTPErrorOrRedirect(data, url);
	});
}

function testPoller() {
	var url = urlPath+'plugins/intropage/intropage.php?&action=autoreload';

	$.get(url)
	.done(function(data) {
		checkForRedirects(data, url);

		if (data == 1) {
			$('#panel_container li').each(function() {
				var panel_id = $(this).attr('id').split('_').pop();

				reload_panel(panel_id, false, false);
				Pace.stop();
		    });

			setPageRefresh();
		}
	})
	.fail(function(data) {
		getPresentHTTPErrorOrRedirect(data, url);
	});
}

// Bump a card's grid-span height class and data-height one step so the panel
// resizes immediately, before the server round-trip persists the new height.
function intropage_resize_card(card, dir) {
	var $card = $(card);
	var parts = ($card.attr('class') || '').match(/panel_(\d)_(\d|full)\b/);

	if (!parts) {
		return null;
	}

	if ($card.attr('data-favourite-graph') === '1') {
		var next = dir === 'grow' && parts[2] === '1' ? '2' :
			(dir === 'shrink' && parts[2] === '2' ? '1' : null);

		if (next === null) {
			return null;
		}

		var oldClass = 'panel_' + parts[1] + '_' + parts[2];
		var newClass = 'panel_' + parts[1] + '_' + next;
		$card.removeClass(oldClass).addClass(newClass);
		resizeGraphsPanel();

		return { from: oldClass, to: newClass };
	}

	var height = Number.parseInt(parts[1], 10);
	var width  = parts[2];
	var max    = Number.parseInt($card.attr('data-height-max') || '3', 10);

	if (dir === 'grow' && height < max) {
		height++;
	} else if (dir === 'shrink' && height > 1) {
		height--;
	} else {
		return null;
	}

	var from = 'panel_' + parts[1] + '_' + width;
	var to   = 'panel_' + height + '_' + width;

	$card.removeClass(from).addClass(to);
	$card.attr('data-height', height);

	resizeGraphsPanel();
	resizeCharts();

	return { from: from, to: to };
}

// Card API onResize hook: resize the card at once, save the new height for
// this dashboard, then reload the panel body.
function intropage_card_resize(id, dir, card) {
	var panel_id = String(id).split('_').pop();

	var change = intropage_resize_card(card, dir);

	if (!change) {
		return;
	}

	var action = (dir === 'grow') ? 'heightmore' : 'heightless';
	var url = urlPath + 'plugins/intropage/intropage.php';
	var resize = {
		header: 'false',
		intropage_action: action,
		panel_id: panel_id,
		dashboard_id: dashboard_id,
		__csrf_magic: csrfMagicToken
	};

	// Return the request and its follow-up reload so the Card API holds a
	// refresh of this panel until the resize has fully landed.
	var request = $.post(url, resize);

	request.fail(function(data) {
		// Roll back the optimistic resize, unless an overlapping resize already moved it on.
		var $card = $(card);
		if ($card.hasClass(change.to)) {
			$card.removeClass(change.to).addClass(change.from);
			if ($card.attr('data-favourite-graph') !== '1') {
				$card.attr('data-height', change.from.split('_')[1]);
			}
			resizeGraphsPanel();
			resizeCharts();
		}
		getPresentHTTPErrorOrRedirect(data, url);
	});

	// reload_panel() has already put the new body in place. Resolve without a
	// value: the Card API treats a string result as replacement markup for the
	// whole card and would swap the card for the bare header and body fragment.
	return request.then(function() {
		return reload_panel(panel_id, true, false);
	}).then(function() {
		return undefined;
	});
}

// Open a panel's details view in the shared modal dialog.
function intropage_open_details(panel_id) {
	var url = urlPath + 'plugins/intropage/intropage.php?action=details&panel_id=' + panel_id + '&dashboard_id=' + dashboard_id;

	$.get(url)
	.done(function(data) {
		checkForRedirects(data, url);

		$('#overlay_detail').html(data);

		var width = $('#overlay_detail').textWidth() + 150;
		var graph = $('#overlay_detail img.intrograph');

		if (graph.length) {
			width = Math.max(width, 800);
			graph.css({ 'max-width': '100%', height: 'auto' });
		}

		var windowWidth = $(window).width();

		if (width > 1200) {
			width = 1200;
		}

		if (width > windowWidth) {
			width = windowWidth - 50;
		}

		$('#overlay').dialog({
			modal: true,
			autoOpen: true,
			buttons: [{
				text: intropage_text_close,
				click: function() {
					$(this).dialog('destroy');
					$('#overlay_detail').empty();
				},
				icon: 'ui-icon-heart'
			}],
			width: width,
			maxHeight: Math.min(650, $(window).height() - 40),
			resizable: true,
			title: intropage_text_panel_details,
		});

		$('#block').on('click', function() {
			$('#overlay').dialog('close');
		});
	})
	.fail(function(data) {
		getPresentHTTPErrorOrRedirect(data, url);
	});
}

// Open the dashboard settings (dashboard names and panel update frequencies)
// in a non-modal dialog. Saving posts the form and reloads the dashboard so
// the new names show in the Dashboard dropdown. The cog stays usable while the
// dialog is open, so it brings back the open dialog, keeping its edits and any
// pending save, instead of loading a second one.
var intropage_settings_loading = false;

function intropage_open_settings() {
	var url   = urlPath + 'plugins/intropage/intropage.php';
	var $open = $('#intropage_settings_dialog');

	if ($open.length && $open.dialog('instance')) {
		$open.dialog('moveToTop');

		return;
	}

	if (intropage_settings_loading) {
		return;
	}

	intropage_settings_loading = true;

	$.get(url, { action: 'configure', header: 'false' })
	.done(function(data) {
		intropage_settings_loading = false;

		checkForRedirects(data, url);

		// a dialog opened meanwhile keeps its edits; drop this late reply
		if ($('#intropage_settings_dialog').dialog('instance')) {
			return;
		}

		$('#intropage_settings_dialog').remove();

		var $dialog = $('<div id="intropage_settings_dialog"></div>').html(data).appendTo('body');
		var $form   = $dialog.find('form');
		var saving  = false;

		function save() {
			if (saving) {
				return;
			}

			saving = true;

			var $buttons = $dialog.parent().find('.ui-dialog-buttonpane button').button('disable');
			var fields   = $form.serializeArray().filter(function(field) {
				return field.name !== '__csrf_magic' && field.name !== 'header';
			});

			fields.push({ name: 'header', value: 'false' });
			fields.push({ name: '__csrf_magic', value: csrfMagicToken });

			$.post(url, $.param(fields))
			.done(function() {
				saving = false;

				$dialog.dialog('destroy').remove();
				load_dashboard(dashboard_id);
			})
			.fail(function(reply) {
				saving = false;

				$buttons.button('enable');

				getPresentHTTPErrorOrRedirect(reply, url);
			});
		}

		$form.on('submit', function(event) {
			event.preventDefault();
			save();
		});

		$dialog.dialog({
			modal: false,
			autoOpen: true,
			title: intropage_text_settings,
			width: Math.min(800, $(window).width() - 50),
			maxHeight: Math.min(750, $(window).height() - 40),
			resizable: true,
			buttons: [{
				text: intropage_text_cancel,
				click: function() {
					$(this).dialog('close');
				}
			}, {
				text: intropage_text_save,
				click: save
			}],
			// keep the dialog open until a pending save finishes
			beforeClose: function() {
				return !saving;
			},
			close: function() {
				$(this).dialog('destroy').remove();
			}
		});

		// skin the form's controls now that they sit in the dialog, so select
		// menus open inside it
		applySkin();

		$dialog.dialog('option', 'position', { my: 'center', at: 'center', of: window });
	})
	.fail(function(data) {
		intropage_settings_loading = false;

		getPresentHTTPErrorOrRedirect(data, url);
	});
}

/* A panel's chart is drawn by an inline bb.generate() script returned with the
 * reloaded markup. A strict Content-Security-Policy can run that nonce'd inline
 * script asynchronously, after reload_panel()'s resizeCharts() has already run;
 * resizeCharts() is then a no-op (the SVG does not exist yet) and the chart
 * keeps the size it was generated at until an unrelated window resize fires
 * resizeCharts() again. Watch the wrapper and resize the chart once it has
 * actually rendered, so the panel never waits for a window resize.
 *
 * A fixed count of requestAnimationFrame callbacks is not a stable deadline:
 * its wall-clock span shrinks with the display refresh rate (e.g. ~333ms at
 * 60Hz but ~83ms at 240Hz) and can stop before a slow render. Use a one-shot
 * MutationObserver plus a wall-clock timeout instead. */
function resizeChartWhenRendered(panel_id) {
	var $wrapper = $('#panel_'+panel_id).find('.chart_wrapper');

	if (!$wrapper.length) {
		return;
	}

	// Already rendered: resize this chart now.
	if ($wrapper.find('svg').length) {
		resizeChart($wrapper);

		return;
	}

	var settled  = false;
	var observer = null;
	var deadline = null;

	function finish() {
		if (settled) {
			return;
		}

		settled = true;

		if (observer != null) {
			observer.disconnect();
		}

		if (deadline != null) {
			clearTimeout(deadline);
		}

		resizeChart($wrapper);
	}

	if (window.MutationObserver) {
		observer = new MutationObserver(function() {
			if ($wrapper.find('svg').length) {
				finish();
			}
		});

		observer.observe($wrapper.get(0), { childList: true, subtree: true });
	}

	// Stop waiting after a fixed wall-clock deadline (independent of the display
	// refresh rate) whether or not the chart ever rendered.
	deadline = setTimeout(finish, 3000);
}

// The latest load started for each panel; a response of an older load (e.g.
// the initial or automatic reload still running when the filter changed) is
// dropped so it cannot overwrite the newer result.
var intropage_reload_generation = {};

// The width part of the grid span class (panel_<rows>_<width>) for each width
// a panel can be dragged to.
var intropage_width_spans = { quarter: '1', half: '2', full: 'full' };

// Give every card on the dashboard its resize handles: the right edge
// changes the width, the bottom edge the rows and the corner both. A card
// whose height is fixed (no grow or shrink tool) resizes in width only.
function intropage_init_edge_resize() {
	$('#panel_container > li.grid_item').each(function() {
		var card = $(this);

		if (card.children('.intropage_resize_edge').length) {
			return;
		}

		card.addClass('intropage_resizable');

		$.each(card.attr('data-favourite-graph') === '1' ? ['e'] : ['e', 's', 'se'], function(index, axis) {
			$('<span class="intropage_resize_edge" aria-hidden="true"></span>')
				.addClass('intropage_resize_' + axis)
				.attr('data-axis', axis)
				.attr('title', typeof intropage_text_resize === 'string' ? intropage_text_resize : '')
				.appendTo(card);
		});
	});

	$('#panel_container').off('pointerdown.intropageResize')
		.on('pointerdown.intropageResize', '.intropage_resize_edge', function(event) {
			intropage_start_edge_resize(this, event.originalEvent);
		});
}

// The grid size a drag to (x, y) gives a card: the width is the nearest whole
// number of columns, mapped to quarter (one column), half (two up to all but
// one) or full (every column), and the rows the nearest multiple of the
// card's row height, 1 up to the card's most rows (3 unless data-height-max).
function intropage_snap_size(metrics, x, y) {
	var span = Math.round((x - metrics.left + metrics.gap) / (metrics.track + metrics.gap));
	var rows = Math.round((y - metrics.top) / metrics.rowUnit);

	span = Math.max(1, Math.min(metrics.columns, span));
	rows = Math.max(1, Math.min(metrics.maxRows, rows));

	return {
		width: span >= metrics.columns ? 'full' : (span >= 2 ? 'half' : 'quarter'),
		rows: rows
	};
}

// Drag a card edge: the card snaps to the size under the pointer while
// dragging, and on release the new size is saved for this dashboard.
function intropage_start_edge_resize(handle, event) {
	var $card = $(handle).closest('li.grid_item');
	var grid  = document.getElementById('panel_container');
	var parts = ($card.attr('class') || '').match(/panel_(\d)_(\d|full)\b/);

	if (!parts || !grid || event.button !== 0) {
		return;
	}

	// a handle never starts a text selection, even when it cannot resize
	event.preventDefault();

	var style   = getComputedStyle(grid);
	var tracks  = style.gridTemplateColumns.split(' ').filter(function(track) { return track !== ''; });
	var rect    = $card[0].getBoundingClientRect();
	var axis    = $(handle).attr('data-axis');
	var favourite = $card.attr('data-favourite-graph') === '1';
	var from    = { rows: Number.parseInt(parts[1], 10), span: parts[2] };
	var metrics = {
		left: rect.left,
		top: rect.top,
		columns: tracks.length,
		track: Number.parseFloat(tracks[0]) || rect.width,
		gap: Number.parseFloat(style.columnGap) || 0,
		rowUnit: rect.height / from.rows,
		maxRows: Number.parseInt($card.attr('data-height-max') || '3', 10)
	};

	// Below three columns (narrow screens) every width spans the whole row.
	var sizeWidth  = axis !== 's' && metrics.columns >= 3;
	var sizeHeight = !favourite && axis !== 'e' && $card.find('[data-tool="grow"], [data-tool="shrink"]').length > 0;

	if (!sizeWidth && !sizeHeight) {
		return;
	}

	event.stopPropagation();

	var size = { width: null, rows: from.rows };

	function move(e) {
		var snap = intropage_snap_size(metrics, e.clientX, e.clientY);

		size.width = sizeWidth ? (favourite && snap.width === 'full' ? 'half' : snap.width) : null;
		size.rows  = sizeHeight ? snap.rows : from.rows;

		intropage_set_span($card, size.rows, size.width ? intropage_width_spans[size.width] : from.span);
	}

	function end(e) {
		document.removeEventListener('pointermove', move);
		document.removeEventListener('pointerup', end);
		document.removeEventListener('pointercancel', end);
		$card.removeClass('intropage_resizing');

		// a cancelled drag (the browser took the gesture) puts the card back
		if (e.type === 'pointercancel') {
			intropage_set_span($card, from.rows, from.span);
		} else {
			// the returned chain handles its own failure (it rolls the card back)
			void intropage_finish_edge_resize($card, from, size);
		}
	}

	$card.addClass('intropage_resizing');

	document.addEventListener('pointermove', move);
	document.addEventListener('pointerup', end);
	document.addEventListener('pointercancel', end);
}

// Give a card the grid span class of the given rows and width part.
function intropage_set_span($card, rows, span) {
	$card.removeClass(function(index, names) {
		return (names.match(/\bpanel_\d_(\d|full)\b/g) || []).join(' ');
	}).addClass('panel_' + rows + '_' + span);
}

// Save an edge resize. The width is posted as one change and the rows as grow
// or shrink steps from the old height through intropage_card_resize(), the
// same path as the card's own tools, which also reloads the panel.
function intropage_finish_edge_resize($card, from, size) {
	var id       = $card.attr('id');
	var panel_id = String(id).split('_').pop();
	var span     = size.width ? intropage_width_spans[size.width] : from.span;
	var steps    = size.rows - from.rows;
	var url      = urlPath + 'plugins/intropage/intropage.php';
	var chain    = Promise.resolve();

	// Back to the old rows, so each grow or shrink step moves one row.
	intropage_set_span($card, from.rows, span);

	if (span !== from.span) {
		chain = Promise.resolve($.post(url, {
			header: 'false',
			intropage_action: 'width_' + size.width,
			panel_id: panel_id,
			dashboard_id: dashboard_id,
			__csrf_magic: csrfMagicToken
		})).catch(function(data) {
			intropage_set_span($card, from.rows, from.span);
			getPresentHTTPErrorOrRedirect(data, url);

			throw new Error('width not saved');
		});
	}

	for (var i = 0; i < Math.abs(steps); i++) {
		chain = chain.then(function() {
			return intropage_card_resize(id, steps > 0 ? 'grow' : 'shrink', $card[0]);
		});
	}

	return chain.then(function() {
		if (steps === 0 && span !== from.span) {
			return reload_panel(panel_id, false, false);
		}
	}).then(function() {
		resizeGraphsPanel();
		resizeCharts();
	}, function() {});
}

function reload_panel(panel_id, forced_update, refresh) {
	var generation = (intropage_reload_generation[panel_id] || 0) + 1;

	intropage_reload_generation[panel_id] = generation;

	if (!refresh) {
		$('#panel_'+panel_id).find('.panel_wrapper').css('opacity',0);
		$('#panel_'+panel_id).find('.panel_wrapper').fadeIn('slow');
	}

	var url = urlPath+'plugins/intropage/intropage.php?action=reload&force='+forced_update+'&panel_id='+panel_id+'&dashboard_id='+dashboard_id;

	return $.get(url)
	.done(function(data) {
		if (intropage_reload_generation[panel_id] !== generation) {
			return;
		}

		checkForRedirects(data, url);

		if ($('#panel_'+panel_id).find('.chart_wrapper').length) {
			var chart_id = $('#panel_'+panel_id).find('.chart_wrapper').attr('id');

			if (panels[chart_id] != undefined) {
				panels[chart_id].destroy();
			}
		}

		$('#panel_'+panel_id).find('.panel_wrapper').empty().html(data);

		if (!refresh) {
			$('#panel_'+panel_id).find('.panel_wrapper').css('opacity', 1);
		}

		resizeGraphsPanel();
		resizeCharts();
		resizeChartWhenRendered(panel_id);
		ajaxAnchors();
	})
	.fail(function(data) {
		if (intropage_reload_generation[panel_id] !== generation) {
			return;
		}

		// Reload failed: the header (and its spinning glyph) is not replaced, so clear the spin here.
		$('#reloadid_'+panel_id+' i').removeClass('fa-spin');
		$('#panel_'+panel_id).find('.panel_data').html(intropage_text_data_error);
	});
}

function reload_all() {
	if ($('#overlay').dialog('instance') === undefined) {
		$('#panel_container li.grid_item').each(function() {
			var panel_id = $(this).attr('id').split('_').pop();

			reload_panel(panel_id, false, true);
		});
	} else if (!$('#overlay').dialog('isOpen')) {
		$('#panel_container li.grid_item').each(function() {
			var panel_id = $(this).attr('id').split('_').pop();

			reload_panel(panel_id, false, true);
		});
	}

	Pace.stop();
	setPageRefresh();
}


