// Tabs of the Containers page: Information and Maintenance are loaded into the page, which is
// not reloaded. Their own pages still work, and are used when the content cannot be loaded.
// Loaded before the script of the page: everything it needs from there is looked up when used.
$(function() {
	var form = $('#iform'), panel = $('#bastille-tab-panel'), links = $('#tabnav a');
	if (!panel.length || !window.fetch) return;
	var pages = {
		containers: 'bastille_manager_gui.php',
		information: 'bastille_manager_info.php',
		maintenance: 'bastille_manager_maintenance.php'
	};
	var current = 'containers', wanted = 'containers', webTerminal = option('bastille_show_web_terminal_button');

	function option(name) {
		return localStorage.getItem(name) === 'true';
	}
	function mark(name) {
		links.each(function() {
			var active = $(this).attr('href') === pages[name];
			$(this).parent().toggleClass('tabact', active).toggleClass('tabinact', !active);
		});
		history.replaceState(null, '', name === 'containers' ? location.pathname : '#' + name);
	}
	// the options of Maintenance apply as soon as the list is back
	function showContainers() {
		current = 'containers';
		panel.hide().empty();
		form.show();
		var refresh = option('bastille_show_refresh_button'), terminal = option('bastille_show_web_terminal_button');
		stopAutoRefresh();
		$('#refresh-controls').toggle(refresh);
		if (refresh) startAutoRefresh();
		if (refresh || terminal !== webTerminal) updateJailTable();
		webTerminal = terminal;
	}
	function show(name) {
		wanted = name;
		if (name === 'containers') {
			mark(name);
			if (current !== name) showContainers();
			return;
		}
		mark(name);
		fetch(pages[name] + '?fragment=1', { credentials: 'same-origin', cache: 'no-store' })
			.then(function(response) { return response.text(); })
			.then(function(html) {
				// another tab was chosen while this one was loading
				if (wanted !== name) return;
				// the session ended, or something failed: let the page itself say it
				if (html.indexOf('data-bastille-fragment="' + name + '"') < 0) throw new Error(name);
				current = name;
				stopAutoRefresh();
				form.hide();
				panel.show().html(html);
				$('#back-to-top').removeClass('visible');
			})
			.catch(function() {
				if (wanted === name) location.assign(pages[name]);
			});
	}
	links.on('click', function(e) {
		var href = $(this).attr('href');
		var name = Object.keys(pages).filter(function(key) { return pages[key] === href; })[0];
		if (!name) return;
		// XigmaNAS shows its spinner on every click on the tabs, expecting the page to be left
		e.stopPropagation();
		if (e.ctrlKey || e.metaKey || e.shiftKey) return;
		e.preventDefault();
		show(name);
	});
	var first = location.hash.slice(1);
	if (!pages[first]) first = 'containers';
	mark(first);
	// after the page has started its own refresh, which this would stop
	if (first !== 'containers') $(window).on('load', function() { show(first); });
});
