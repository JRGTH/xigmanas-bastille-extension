<?php
/*
    bastille_manager_gui.php

    Copyright (c) 2019-2026 José Rivera (joserprg@gmail.com).
    All rights reserved.

    Portions of XigmaNAS® (https://www.xigmanas.com).
    Copyright (c) 2018 XigmaNAS® <info@xigmanas.com>.
    XigmaNAS® is a registered trademark of Michael Zoon (zoon01@xigmanas.com).
    All rights reserved.

    Redistribution and use in source and binary forms, with or without
    modification, are permitted provided that the following conditions
    are met:
    1. Redistributions of source code must retain the above copyright
        notice, this list of conditions and the following disclaimer.
    2. Redistributions in binary form must reproduce the above copyright
        notice, this list of conditions and the following disclaimer in the
        documentation and/or other materials provided with the distribution.
    3. Neither the name of the developer nor the names of contributors
        may be used to endorse or promote products derived from this software
        without specific prior written permission.

    THIS SOFTWARE IS PROVIDED BY THE DEVELOPER ``AS IS'' AND
    ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
    IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE
    ARE DISCLAIMED.  IN NO EVENT SHALL THE DEVELOPER OR CONTRIBUTORS BE LIABLE
    FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
    DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS
    OR SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION)
    HOWEVER CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT
    LIABILITY, OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY
    OUT OF THE USE OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF
    SUCH DAMAGE.
*/

require_once 'auth.inc';
require_once 'guiconfig.inc';
require_once 'bastille_manager-lib.inc';
require_once 'BastilleManagerMwExecParallel.php';
require_once __DIR__ . '/BastilleReleaseView.php';
require_once __DIR__ . '/BastilleTerminalPalettes.php';

$img_path = [
    'add' => 'images/add.png',
    'mod' => 'images/edit.png',
    'del' => 'images/delete.png',
    'loc' => 'images/locked.png',
    'unl' => 'images/unlocked.png',
    'mai' => 'images/maintain.png',
    'inf' => 'images/info.png',
    'ena' => 'images/status_enabled.png',
    'dis' => 'images/status_disabled.png',
    'mup' => 'images/up.png',
    'mdn' => 'images/down.png'
];

// --- START AUTO-REFRESH LOGIC ---
if (isset($_GET['action']) && $_GET['action'] === 'refresh_table') {
    error_reporting(0);
    ini_set('display_errors', 0);
    ob_start();

    // Fetch fresh data
    $jls_list = [];
    if (function_exists('get_jail_infos')) {
        $jls_list = get_jail_infos();
    }

    // Return JSON
    ob_clean();
    header('Content-Type: application/json');
    header('Cache-Control: no-cache');
    echo json_encode([
        'success' => true,
        'jails' => $jls_list ?: []
    ]);
    exit;
}
// --- END AUTO-REFRESH LOGIC ---

$sphere_scriptname = basename(__FILE__);
$sphere_scriptname_child = 'bastille_manager_util.php';
$sphere_header = 'Location: '.$sphere_scriptname;
$sphere_header_parent = $sphere_header;
$sphere_array = [];
$sphere_record = [];
$checkbox_member_name = 'checkbox_member_array';
$checkbox_member_array = [];
$checkbox_member_record = [];
$gt_record_add = gtext('Create new jail');
$gt_record_mod = gtext('Utilities');
$gt_selection_start = gtext('Start Selected');
$gt_selection_stop = gtext('Stop Selected');
$gt_selection_restart = gtext('Restart Selected');
$gt_selection_autoboot = gtext('Auto-boot Selected');
$gt_record_conf = gtext('Jail Configuration');
$gt_record_inf = gtext('Information');
$gt_selection_start_confirm = gtext('Do you really want to start selected jail(s)?');
$gt_selection_stop_confirm = gtext('Do you want to stop the selected jail(s)?');
$gt_selection_restart_confirm = gtext('Do you want to restart the selected jail(s)?');
$gt_selection_autoboot_confirm = gtext('Do you want to set auto-boot on selected jail(s)?');

$jls_list = get_jail_infos();
$sphere_array = $jls_list;

if (!initial_install_banner()):
    $errormsg = gtext('Bastille Initial Configuration:')
            . ' '
            . '<a href="' . 'bastille_manager_config.php' . '">'
            . gtext('Please check and configure ZFS support option first.')
            . '</a>'
            . '</br>'
            . gtext('Alternatively to skip this step:')
            . ' '
            . '<a href="' . 'bastille_manager_maintenance.php' . '">'
            . gtext('Please click here then push "Save" button.')
            . '</a>';
    $prerequisites_ok = false;
endif;

$zfs_status = get_state_zfs();
if ($zfs_status == "Invalid ZFS configuration"):
    // Warning if invalid ZFS configuration.
    $input_errors[] = gtext("WARNING: Invalid ZFS configuration detected.");
endif;

if ($_POST):
    if (isset($_POST['apply']) && $_POST['apply']):
        $ret = array('output' => [], 'retval' => 0);
        if (!file_exists($d_sysrebootreqd_path)):
            // Process notifications
        endif;
        $savemsg = get_std_save_message($ret['retval']);
        if ($ret['retval'] == 0):
            updatenotify_delete($sphere_notifier);
            header($sphere_header);
            exit;
        endif;
        updatenotify_delete($sphere_notifier);
        $errormsg = implode("\n", $ret['output']);
    endif;

    if (isset($_POST['start_selected_jail']) && $_POST['start_selected_jail']):
        $checkbox_member_array = isset($_POST[$checkbox_member_name]) ? $_POST[$checkbox_member_name] : [];
        $commands = [];

        foreach ($checkbox_member_array as $checkbox_member_record):
            if (false !== ($index = array_search_ex($checkbox_member_record, $sphere_array, 'jailname'))):
                if (!isset($sphere_array[$index]['protected'])):
                    $commands[] = "/usr/local/bin/bastille start {$checkbox_member_record}";
                endif;
            endif;
        endforeach;

        if (!empty($commands)):
            $executor = new BastilleManagerMwExecParallel($commands);
            $results = $executor->executeWithSelect();

            $success_count = 0;
            $fail_count = 0;

            foreach ($results as $result):
                if ($result['return_code'] == 0):
                    $success_count++;
                else:
                    $fail_count++;
                endif;
            endforeach;

        if (function_exists('invalidate_jail_cache')) {
            invalidate_jail_cache();
        }

        if ($fail_count > 0):
            $errormsg = sprintf(gtext("Started %d jail(s), failed %d jail(s)."), $success_count, $fail_count);
        else:
            $savemsg = sprintf(gtext("%d jail(s) started successfully."), $success_count);
        endif;

    header($sphere_header);
endif;
endif;

if (isset($_POST['stop_selected_jail']) && $_POST['stop_selected_jail']):
    $checkbox_member_array = isset($_POST[$checkbox_member_name]) ? $_POST[$checkbox_member_name] : [];
    $commands = [];

    foreach ($checkbox_member_array as $checkbox_member_record):
        if (false !== ($index = array_search_ex($checkbox_member_record, $sphere_array, 'jailname'))):
            if (!isset($sphere_array[$index]['protected'])):
                $commands[] = "/usr/local/bin/bastille stop {$checkbox_member_record}";
            endif;
        endif;
    endforeach;

    if (!empty($commands)):
        $executor = new BastilleManagerMwExecParallel($commands);
        $results = $executor->executeWithSelect();

        $success_count = 0;
        $fail_count = 0;

        foreach ($results as $result):
            if ($result['return_code'] == 0):
                $success_count++;
            else:
                $fail_count++;
            endif;
        endforeach;

    if (function_exists('invalidate_jail_cache')) {
        invalidate_jail_cache();
    }

    if ($fail_count > 0):
        $errormsg = sprintf(gtext("Stopped %d jail(s), failed %d jail(s)."), $success_count, $fail_count);
    else:
        $savemsg = sprintf(gtext("%d jail(s) stopped successfully."), $success_count);
    endif;

header($sphere_header);
endif;
endif;

if (isset($_POST['restart_selected_jail']) && $_POST['restart_selected_jail']):
    $checkbox_member_array = isset($_POST[$checkbox_member_name]) ? $_POST[$checkbox_member_name] : [];
    $commands = [];

    foreach ($checkbox_member_array as $checkbox_member_record):
        if (false !== ($index = array_search_ex($checkbox_member_record, $sphere_array, 'jailname'))):
            if (!isset($sphere_array[$index]['protected'])):
                $commands[] = "/usr/local/bin/bastille restart {$checkbox_member_record}";
            endif;
        endif;
    endforeach;

    if (!empty($commands)):
        $executor = new BastilleManagerMwExecParallel($commands);
        $results = $executor->executeWithSelect();

        $success_count = 0;
        $fail_count = 0;

        foreach ($results as $result):
            if ($result['return_code'] == 0):
                $success_count++;
            else:
                $fail_count++;
            endif;
        endforeach;

    if (function_exists('invalidate_jail_cache')) {
        invalidate_jail_cache();
    }

    if ($fail_count > 0):
        $errormsg = sprintf(gtext("Restarted %d jail(s), failed %d jail(s)."), $success_count, $fail_count);
    else:
        $savemsg = sprintf(gtext("%d jail(s) restarted successfully."), $success_count);
    endif;

header($sphere_header);
endif;
endif;

if (isset($_POST['autoboot_selected_jail']) && $_POST['autoboot_selected_jail']):
    $checkbox_member_array = isset($_POST[$checkbox_member_name]) ? $_POST[$checkbox_member_name] : [];
    $commands = [];

    foreach ($checkbox_member_array as $checkbox_member_record):
        if (false !== ($index = array_search_ex($checkbox_member_record, $sphere_array, 'jailname'))):
            if (!isset($sphere_array[$index]['protected'])):
                $commands[] = "/usr/local/bin/bastille config {$checkbox_member_record} set boot on";
            endif;
        endif;
    endforeach;

    if (!empty($commands)):
        $executor = new BastilleManagerMwExecParallel($commands);
        $results = $executor->executeWithSelect();

        $success_count = 0;
        $fail_count = 0;

        foreach ($results as $result):
            if ($result['return_code'] == 0):
                $success_count++;
            else:
                $fail_count++;
            endif;
        endforeach;

    if (function_exists('invalidate_jail_cache')) {
        invalidate_jail_cache();
    }

    if ($fail_count > 0):
        $errormsg = sprintf(gtext("Set autoboot on %d jail(s), failed %d jail(s)."), $success_count, $fail_count);
    else:
        $savemsg = sprintf(gtext("Autoboot set on %d jail(s) successfully."), $success_count);
    endif;

header($sphere_header);
endif;
endif;
endif;

$pgtitle = [gtext("Extensions"), gtext('Bastille'), gtext('Manager')];
include 'fbegin.inc';
?>
<?php
require_once __DIR__ . '/BastilleAssets.php';
$assets = new BastilleAssets($versionfile, __DIR__);
echo $assets->styleTags([...BastilleAssets::EDITOR_STYLES, 'bastille-table.css']);
?>
<?php // Tells the user when a Base Releases download/destroy left running ends, wherever they are. ?>
<script>window.RELEASE_CONFIG = <?=(new BastilleReleaseView(gtext(...)))->watchConfig('bastille_manager_tarballs.php');?>;</script>
<?=$assets->importMapTag();?>
<script type="module" src="<?=$assets->url('js/release_watch_main.js');?>"></script>
<script type="text/javascript">
//<![CDATA[
var currentEvtSource = null; // Global variable to track current SSE connection
var refreshAbortController = null; // Controller to abort fetch requests

$(window).on("load", function() {
	// Init action buttons
	$("#start_selected_jail").click(function () {
        stopAutoRefresh(); // Pause for safety
		return confirm('<?=$gt_selection_start_confirm;?>');
	});
	$("#stop_selected_jail").click(function () {
        stopAutoRefresh();
		return confirm('<?=$gt_selection_stop_confirm;?>');
	});
	$("#restart_selected_jail").click(function () {
        stopAutoRefresh();
		return confirm('<?=$gt_selection_restart_confirm;?>');
	});
	$("#autoboot_selected_jail").click(function () {
        stopAutoRefresh();
    	return confirm('<?=$gt_selection_autoboot_confirm;?>');
    });
    // Disable action buttons.
    disableactionbuttons(true);
    $("#iform").submit(function() { spinner(); });
    $(".spin").click(function() { spinner(); });

	// Mobile cards: tap the name to expand/collapse the jail details
	applyExpandedCards();
	markEmptyCells();

	syncJailFilterStyle();

	// Filter (mobile): typing filters the cards, selecting a jail keeps it visible
	$('#jail-filter').on('input', applyJailFilter);
	$(document).on('change', "table.area_data_selection input[type='checkbox']", applyJailFilter);

	// Back to top button. The XigmaNAS layout may scroll an inner container instead of
	// the window, so listen to every scroll (capture phase) and remember what moved.
	// The button hangs from <body>, so no ancestor (transform/overflow) can break position:fixed
	$('<button type="button" id="back-to-top"><svg class="back-to-top-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg></button>')
		.attr({ title: '<?=gtext('Back to top');?>', 'aria-label': '<?=gtext('Back to top');?>' })
		.appendTo('body');
	var backToTopScroller = null;
	document.addEventListener('scroll', function(e) {
		var isDoc = (e.target === document);
		var el = isDoc ? window : e.target;
		var top = isDoc ? (window.pageYOffset || document.documentElement.scrollTop) : e.target.scrollTop;
		if (top > 300) {
			backToTopScroller = el;
			$('#back-to-top').addClass('visible');
		} else if (el === backToTopScroller) {
			$('#back-to-top').removeClass('visible');
		}
	}, true);
	$(document).on('click', '#back-to-top', function() {
		(backToTopScroller || window).scrollTo({ top: 0, behavior: 'smooth' });
	});
	$(document).on('click', 'table.area_data_selection > tbody > tr > td:nth-child(3)', function() {
		if (!window.matchMedia('(max-width: 768px)').matches) return;
		var $row = $(this).parent();
		$row.toggleClass('expanded');
		var jails = getExpandedCards();
		var name = String($row.attr('data-jail'));
		jails = $row.hasClass('expanded') ? jails.concat([name]) : jails.filter(function(j) { return j !== name; });
		try { localStorage.setItem('bastille_expanded_jails', JSON.stringify(jails)); } catch (e) {}
	});

	// Attempt to load the previously saved interval
	var savedInterval = localStorage.getItem('bastille_refresh_interval');
    if (savedInterval !== null) {
        $("#refresh-interval").val(savedInterval);
        autoRefresh.interval = parseInt(savedInterval);
    }
	// --- REFRESH INIT
    if (localStorage.getItem('bastille_show_refresh_button') === 'true') {
        $("#refresh-controls").show();
        startAutoRefresh();
    }

    // Force update if web-terminal button is enabled to show it immediately
    if (localStorage.getItem('bastille_show_web_terminal_button') === 'true') {
        updateJailTable();
    }

    $("#refresh-now").click(function() {
        updateJailTable();
    });

    // save interval value in local storage
    $("#refresh-interval").change(function() {
        var val = parseInt($(this).val());
        localStorage.setItem('bastille_refresh_interval', val);
        stopAutoRefresh();
        if (val > 0) {
            autoRefresh.interval = val;
            startAutoRefresh();
        }
    });

    initSimpleResize();

    $(document).on('click', "input[name='<?=$checkbox_member_name;?>[]']", function() {
        controlactionbuttons(this, '<?=$checkbox_member_name;?>[]');
    });
    // Close web-terminal modal
    $("#web-terminal-close").click(function() {
        if (document.fullscreenElement) {
            document.exitFullscreen();
        }
        $("#web-terminal-settings-panel").hide();
        $("#web-terminal-modal").fadeOut(200, function() {
            $("#web-terminal-iframe-container").empty(); // Destroy iframe completely
            $("#web-terminal-content").removeClass('fullscreen');
            setTerminalSizeButton(false);
        });
    });

    // Pop-out web-terminal button
    $("#web-terminal-popout").click(function(e) {
        e.preventDefault();
        var jailname = $(this).data('jail');
        if (jailname) {
            // Close modal first
            $("#web-terminal-close").click();
            // Open new tab with direct web-terminal URL
            // We use the same backend script, which will launch a NEW ttyd instance
            window.open('bastille_manager_web_terminal.php?jailname=' + encodeURIComponent(jailname), '_blank');
        }
    });

    // Toggle size / Restore size: the modal fills the page and back.
    $("#web-terminal-size").click(function(e) {
        e.preventDefault();
        setTerminalSizeButton($("#web-terminal-content").toggleClass('fullscreen').hasClass('fullscreen'));
    });

    // Native browser fullscreen (Fullscreen API).
    $("#web-terminal-native-fullscreen").click(function(e) {
        e.preventDefault();
        if (document.fullscreenElement) {
            document.exitFullscreen();
        } else if (document.getElementById('web-terminal-content').requestFullscreen) {
            document.getElementById('web-terminal-content').requestFullscreen();
        }
    });
    document.addEventListener('fullscreenchange', function() {
        var $button = $("#web-terminal-native-fullscreen");
        $button.attr('title', $button.data(document.fullscreenElement ? 'titleOn' : 'titleOff'));
    });

    // Terminal settings (font size and theme), kept in this browser.
    $("#web-terminal-settings").click(function(e) {
        e.preventDefault();
        $("#web-terminal-settings-panel").fadeToggle(150);
    });
    // Click outside the panel closes it. A click inside the iframe does not bubble up here,
    // but it makes this window lose focus.
    function closeSettingsPanel(e) {
        if (e && $(e.target).closest('#web-terminal-settings-panel, #web-terminal-settings').length) {
            return;
        }
        $("#web-terminal-settings-panel:visible").fadeOut(150);
    }
    $(document).on('mousedown', closeSettingsPanel);
    $(window).on('blur', function() { closeSettingsPanel(null); });
    $("#web-terminal-font-reset").click(function() {
        $("#web-terminal-font-size").val(15).trigger('change'); // 15: default of terminalPrefs()
    });
    $("#web-terminal-theme-toggle button").click(function() {
        $("#web-terminal-theme").val($(this).data('theme')).trigger('change');
    });
    $("#web-terminal-font-size, #web-terminal-theme, #web-terminal-palette, #web-terminal-readonly").change(function() {
        saveTerminalPrefs({
            fontSize: parseInt($("#web-terminal-font-size").val(), 10),
            theme: $("#web-terminal-theme").val(),
            palette: $("#web-terminal-palette").val(),
            readOnly: $("#web-terminal-readonly").is(':checked')
        });
        applyTerminalPrefs();
    });
    // The terminal says when it is ready to receive the preferences.
    window.addEventListener('message', function(e) {
        var iframe = document.getElementById('web-terminal-iframe');
        if (iframe && e.source === iframe.contentWindow && e.data && e.data.type === 'bastille-term-ready') {
            applyTerminalPrefs();
            setTimeout(revealTerminal, 120);
        }
        // Ctrl + wheel inside the terminal: keep the new size as the preference.
        if (iframe && e.source === iframe.contentWindow && e.data && e.data.type === 'bastille-term-font') {
            var size = parseInt(e.data.fontSize, 10);
            if (size >= 10 && size <= 24) {
                var prefs = terminalPrefs();
                prefs.fontSize = size;
                saveTerminalPrefs(prefs);
                $("#web-terminal-font-size").val(size);
            }
        }
    });
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', applyTerminalPrefs);

});

function disableactionbuttons(ab_disable) {
	$("#start_selected_jail").prop("disabled", ab_disable);
	$("#stop_selected_jail").prop("disabled", ab_disable);
	$("#restart_selected_jail").prop("disabled", ab_disable);
	$("#autoboot_selected_jail").prop("disabled", ab_disable);
}

function controlactionbuttons(ego, triggerbyname) {
    // Use jQuery selector to count checked checkboxes directly
    var $checkedCheckboxes = $("input[name='" + triggerbyname + "']:checked");
    var ab_disable = ($checkedCheckboxes.length === 0); // If no checkboxes are checked, disable buttons
    disableactionbuttons(ab_disable);
}

// --- WebTerminal LOGIC ---
function openWebTerminal(jailname) {
    // XigmaNAS with its own terminal: the jail opens in a tab of that window.
    // Older versions, or without tmux, keep the ttyd window of this extension.
    if (window.webterminal) {
        window.webterminal.open({ jail: jailname });
        return;
    }
    // Store jailname in the popout button data
    $("#web-terminal-popout").data('jail', jailname);

    // Show loading or something?
    fetch('bastille_manager_web_terminal.php?jailname=' + encodeURIComponent(jailname) + '&format=json')
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.text(); // Get raw text to debug
        })
        .then(text => {
            try {
                const data = JSON.parse(text);
                if (data.success) {
                    $("#web-terminal-title").text(jailname);

                    // Create iframe dynamically
                    var $container = $("#web-terminal-iframe-container");
                    $container.empty();
                    var $iframe = $('<iframe>', {
                        id: 'web-terminal-iframe',
                        src: data.url,
                        frameborder: 0
                    });

                    setupTerminalFocus($iframe);
                    setTimeout(revealTerminal, 2500); // fallback if the ready message never comes

                    $container.append($iframe);
                    var prefs = terminalPrefs();
                    $("#web-terminal-font-size").val(prefs.fontSize);
                    $("#web-terminal-theme").val(prefs.theme);
                    markThemeButton();
                    $("#web-terminal-palette").val(prefs.palette);
                    $("#web-terminal-readonly").prop('checked', prefs.readOnly);
                    $("#web-terminal-lock").toggle(prefs.readOnly);
                    $container.css('background', termBg(prefs));
                    $("#web-terminal-settings-panel").toggleClass('light', resolveTerminalTheme(prefs.theme) === 'light');
                    $("#web-terminal-modal").fadeIn(200);

                } else {
                    alert("Error launching web-terminal: " + data.message);
                }
            } catch (e) {
                console.error("Failed to parse JSON:", text);
                alert("Received invalid response from server. Check server logs for details.");
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert("Failed to connect to web-terminal backend.");
        });
}

function markThemeButton() {
    var theme = $("#web-terminal-theme").val();
    $("#web-terminal-theme-toggle button").each(function() {
        $(this).toggleClass('active', $(this).data('theme') === theme);
    });
}

function revealTerminal() {
    $('#web-terminal-iframe').addClass('ready');
}
// Background of each palette and theme: the margin around the terminal must match
// (palettes are defined in BastilleTerminalPalettes).
var TERM_BG = <?=json_encode(BastilleTerminalPalettes::backgrounds(), JSON_HEX_TAG | JSON_HEX_AMP);?>;
var TERM_DEFAULT_PALETTE = <?=json_encode(BastilleTerminalPalettes::DEFAULT);?>;
function termBg(prefs) {
    return TERM_BG[prefs.palette][resolveTerminalTheme(prefs.theme)];
}
var TERM_PREFS_KEY = 'bastille_terminal_prefs';

function terminalPrefs() {
    var prefs = {};
    try {
        prefs = JSON.parse(localStorage.getItem(TERM_PREFS_KEY) || '{}') || {};
    } catch (e) {
        prefs = {};
    }
    var size = parseInt(prefs.fontSize, 10);
    return {
        fontSize: (size >= 10 && size <= 24) ? size : 15,
        theme: ['dark', 'light', 'auto'].indexOf(prefs.theme) >= 0 ? prefs.theme : 'dark',
        palette: TERM_BG[prefs.palette] ? prefs.palette : TERM_DEFAULT_PALETTE,
        readOnly: prefs.readOnly === true
    };
}

function saveTerminalPrefs(prefs) {
    try {
        localStorage.setItem(TERM_PREFS_KEY, JSON.stringify(prefs));
    } catch (e) {
        // Storage blocked: the choice only lasts until the terminal is closed.
    }
}

function resolveTerminalTheme(theme) {
    if (theme === 'auto') {
        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }
    return theme;
}

// Send the saved font size and theme to the running terminal (no reconnect).
function applyTerminalPrefs() {
    var prefs = terminalPrefs();
    var theme = resolveTerminalTheme(prefs.theme);
    $("#web-terminal-iframe-container").css('background', termBg(prefs));
    $("#web-terminal-settings-panel").toggleClass('light', theme === 'light');
    markThemeButton();
    $("#web-terminal-lock").toggle(prefs.readOnly);
    var iframe = document.getElementById('web-terminal-iframe');
    if (iframe && iframe.contentWindow) {
        iframe.contentWindow.postMessage({ type: 'bastille-term', fontSize: prefs.fontSize, theme: theme, palette: prefs.palette, readOnly: prefs.readOnly }, '*');
    }
}

// Icon and title of the "Toggle size" / "Restore size" button.
function setTerminalSizeButton(maximized) {
    var $button = $("#web-terminal-size");
    $("#web-terminal-size-icon").attr('src', 'ext/bastille/images/' + (maximized ? 'compress' : 'expand') + '-arrows-alt-solid.svg');
    $button.attr('title', $button.data(maximized ? 'titleOn' : 'titleOff'));
}

function setupTerminalFocus(iframe) {
    $(iframe).on('load', function() {
        this.contentWindow.focus();
        $(this).focus();
    });
}

// --- AUTO-REFRESH JS ---
var autoRefresh = {
    enabled: true,
    interval: 30000,
    timerId: null,
    lastUpdate: Date.now(),
    isUpdating: false,
    selectedJails: []
};

function updateJailTable() {
    if (autoRefresh.isUpdating) return;
    autoRefresh.isUpdating = true;

    // Activar spinner
    $("#refresh-spinner").show();

    // Abort previous request if any
    if (refreshAbortController) {
        refreshAbortController.abort();
    }
    refreshAbortController = new AbortController();
    const signal = refreshAbortController.signal;

    // Backup of checked checkboxes for persistence
    autoRefresh.selectedJails = [];
    $("input[name='<?=$checkbox_member_name;?>[]']:checked").each(function() {
        autoRefresh.selectedJails.push($(this).val());
    });

    // Timeout for fetch (10 seconds)
    const fetchTimeout = setTimeout(() => {
        if (refreshAbortController) refreshAbortController.abort();
    }, 10000);

    fetch('bastille_manager_gui.php?action=refresh_table', { signal })
        .then(response => response.json())
        .then(data => {
            clearTimeout(fetchTimeout);
            if (data.success) {
                var table = $("table.area_data_selection");
                var tbody = table.children("tbody");
                // Labels for the mobile card layout, taken from the real headers
                var labels = table.find("thead tr:last-child th").map(function() { return $(this).text().trim(); }).get();
                var cell = function(idx, content) {
                    var td = $('<td class="lcell">').attr('data-label', labels[idx] || '');
                    return (typeof content === 'string') ? td.text(content) : td.append(content);
                };
                tbody.empty();
                data.jails.forEach(function(jail) {
                    var row = $('<tr>').attr('data-jail', jail.jailname);
                    var checkCell = $('<td class="lcelc">').attr('data-label', labels[0] || '');
                    var cb = $('<input type="checkbox">')
                        .attr('name', '<?=$checkbox_member_name;?>[]')
                        .attr('value', jail.jailname)
                        .attr('id', jail.jailname)
                        .prop('checked', autoRefresh.selectedJails.includes(jail.jailname));

                    checkCell.append(cb);
                    row.append(checkCell);

                    // 2. Data Columns
                    row.append(cell(1, jail.id || '-'));
                    row.append(cell(2, jail.name || '-'));
                    row.append(cell(3, jail.boot || '-'));
                    row.append(cell(4, jail.prio || '-'));
                    row.append(cell(5, jail.state || '-'));
                    row.append(cell(6, jail.type || '-'));
                    row.append(cell(7, jail.ip || '-'));
                    row.append(cell(8, jail.ports || '-'));
                    row.append(cell(9, jail.rel || '-'));
                    row.append(cell(10, jail.tags || '-'));
                    row.append(cell(11, jail.interface || '-'));

                    var statImg = (jail.state === "Up") ? '<?=$img_path['ena'];?>' : '<?=$img_path['dis'];?>';
                    row.append(cell(12, $('<img>').attr('src', statImg)));
                    row.append(cell(13, $('<img>').attr('src', jail.logo)));

                    var tools = $('<td class="lcebld">').attr('data-label', labels[14] || '').html('<table class="area_data_selection_toolbox"><tbody><tr>' +
                        '<td><a href="<?=$sphere_scriptname_child;?>?jailname=' + encodeURIComponent(jail.jailname) + '"><img src="<?=$img_path['mai'];?>" class="spin oneemhigh"></a></td>' +
                        '<td><a href="bastille_manager_jconf.php?jailname=' + encodeURIComponent(jail.jailname) + '"><img src="<?=$g_img['mod'];?>"></a></td>' +
                        '<td><a href="bastille_manager_info.php?uuid=' + encodeURIComponent(jail.jailname) + '"><img src="<?=$g_img['inf'];?>"></a></td>' +
                        '</tr></tbody></table>');

                    // WebTerminal Button Logic (Controlled by LocalStorage)
                    if (localStorage.getItem('bastille_show_web_terminal_button') === 'true') {
                        var webTerminalBtn = '';
                        if (jail.state === "Up") {
                            // Changed to call openWebTerminal() instead of direct link
                            webTerminalBtn = '<a href="#" onclick="openWebTerminal(\'' + jail.jailname + '\'); return false;" title="Web terminal">' +
                                                 '<img src="ext/bastille/images/web-terminal.svg" class="web-terminal-icon" alt="Web Terminal" />' +
                                                 '</a>';
                        } else {
                            webTerminalBtn = '<img src="ext/bastille/images/web-terminal.svg" class="web-terminal-icon web-terminal-icon-disabled" alt="web-terminal" title="Jail is down" />';
                        }
                        tools.find('tr').append($('<td>').html(webTerminalBtn));
                    }

                    row.append(tools);

                    tbody.append(row);
                });
                autoRefresh.lastUpdate = Date.now();

                // Restore button state
                controlactionbuttons(null, '<?=$checkbox_member_name;?>[]');

                // Keep the expanded cards (mobile layout) open across refreshes
                applyExpandedCards();
                markEmptyCells();
                applyJailFilter();

                // Reapply saved column widths after updating the table
                applySavedColumnWidths();
                syncResizerHeights();
            }
        })
        .catch(error => {
            if (error.name === 'AbortError') {
                console.log('Fetch aborted');
            } else {
                console.error('Error fetching jail data:', error);
            }
        })
        .finally(() => {
            autoRefresh.isUpdating = false;
            refreshAbortController = null;
            $("#refresh-spinner").hide();
        });
}

function startAutoRefresh() {
    if (autoRefresh.interval > 0) {
        autoRefresh.timerId = setInterval(updateJailTable, autoRefresh.interval);
    }
}

function stopAutoRefresh() {
    if (autoRefresh.timerId) clearInterval(autoRefresh.timerId);
}

function syncResizerHeights() {
    var totalHeight = $("table.area_data_selection").outerHeight();
    $('.resizer').css('height', totalHeight + 'px');
}

// --- JAIL FILTER (mobile layout) ---
// The filter takes its look from the original interval combo (#refresh-interval): same font,
// size, border and colors, whatever theme is active. Inline !important beats the theme's
// own input/focus rules (the cyan background).
function syncJailFilterStyle() {
    var select = document.getElementById('refresh-interval');
    var input = document.getElementById('jail-filter');
    if (!select || !input) return;
    var cs = window.getComputedStyle(select);
    var bg = cs.backgroundColor;
    if (!bg || bg === 'transparent' || bg === 'rgba(0, 0, 0, 0)') bg = '#fff';
    var set = function(prop, value) { input.style.setProperty(prop, value, 'important'); };
    set('font-family', cs.fontFamily);
    set('font-size', cs.fontSize);
    set('background-color', bg);
    set('color', cs.color);
    set('border', cs.borderTopWidth + ' ' + cs.borderTopStyle + ' ' + cs.borderTopColor);
    set('border-radius', cs.borderTopLeftRadius);
}

// --- JAIL FILTER (mobile layout) ---
function applyJailFilter() {
    var query = String($("#jail-filter").val() || '').trim().toLowerCase();
    var visible = 0;
    var $rows = $("table.area_data_selection > tbody > tr[data-jail]");
    $rows.each(function() {
        var $row = $(this);
        // Selected jails always stay visible: hidden checked rows would still be submitted
        var match = query === '' ||
            $row.find("input[type='checkbox']").prop('checked') ||
            $row.text().toLowerCase().indexOf(query) !== -1;
        $row.toggleClass('is-filtered-out', !match);
        if (match) visible++;
    });
    $("#jail-filter-empty").toggleClass('visible', query !== '' && $rows.length > 0 && visible === 0);
}

// --- EMPTY CELLS (mobile layout hides them) ---
function markEmptyCells() {
    $("table.area_data_selection > tbody > tr > td.lcell").each(function() {
        var $td = $(this);
        var empty = !$td.find('img').length && $td.text().replace(/[\s\u00a0]+/g, '') .replace(/^-$/, '') === '';
        $td.toggleClass('is-empty', empty);
    });
}

// --- EXPANDED CARDS (mobile layout) ---
function getExpandedCards() {
    try {
        var jails = JSON.parse(localStorage.getItem('bastille_expanded_jails') || '[]');
        return Array.isArray(jails) ? jails : [];
    } catch (e) {
        return [];
    }
}

function applyExpandedCards() {
    var jails = getExpandedCards();
    $("table.area_data_selection > tbody > tr[data-jail]").each(function() {
        $(this).toggleClass('expanded', jails.indexOf(String($(this).attr('data-jail'))) !== -1);
    });
}

// --- STABLE REDIMENSIONING FUNCTION (without %) ---
function initSimpleResize() {
    var $table = $("table.area_data_selection");
    var $cols = $table.find('colgroup col');
    var $headers = $table.find('thead th');

    // 1. Apply saved widths at the beginning
    applySavedColumnWidths();

    // 2. ADD HANDLES
    $headers.each(function(i) {
        if (i === 0 || i >= $headers.length - 1) {
            return;
        }
        var $resizer = $('<div class="resizer"></div>');
        $(this).append($resizer);
    });
    syncResizerHeights();
    // 3. DRAG LOGIC
    var isResizing = false;
    var startX = 0;
    var $currentCol = null;
    var startWidth = 0;

    $table.on('mousedown', '.resizer', function(e) {
        e.preventDefault();
        e.stopPropagation();
        stopAutoRefresh();

        // Convert all columns to fixed pixels when starting to drag
        $cols.each(function() {
            var w = $(this).width();
            $(this).css('width', w + 'px');
        });

        var idx = $(this).parent().index();
        $currentCol = $cols.eq(idx);

        isResizing = true;
        startX = e.pageX;
        startWidth = $currentCol.width();
        $(this).addClass('resizing');

        $(document).on('mousemove.rsz', function(e) {
            if (!isResizing) return;
            var diff = e.pageX - startX;
            var newW = startWidth + diff;

            if (newW > 30) {
                $currentCol.css('width', newW + 'px');
            }
        });

        $(document).on('mouseup.rsz', function() {
            if (!isResizing) {
                return;
            }
            isResizing = false;
            $('.resizer').removeClass('resizing');
            $(document).off('mousemove.rsz mouseup.rsz');

            // Save widths after resizing
            saveColumnWidths();

            setTimeout(function() {
                // Only resume if enabled
                if (localStorage.getItem('bastille_show_refresh_button') === 'true') {
                    startAutoRefresh();
                }
            }, 500);
        });
    });
}

function saveColumnWidths() {
    var widths = {};
    var $cols = $("table.area_data_selection colgroup col");
    $cols.each(function(index) {
        // We save the width in pixels.
        widths[index] = $(this).css('width');
    });
    localStorage.setItem('bastille_col_widths', JSON.stringify(widths));
}

function applySavedColumnWidths() {
    var saved = localStorage.getItem('bastille_col_widths');
    if (saved) {
        try {
            var widths = JSON.parse(saved);
            var $cols = $("table.area_data_selection colgroup col");
            if (Object.keys(widths).length !== $cols.length) {
                console.log("[Bastille UI] A change in the number of columns has been detected. Resetting the visual cache...");
                localStorage.removeItem('bastille_col_widths');
                return
            }
            $cols.each(function(index) {
                if (widths[index]) {
                    $(this).css('width', widths[index]);
                }
            });
        } catch (e) {
            console.error("Error parsing saved column widths", e);
            localStorage.removeItem('bastille_col_widths');
        }
    }
}
//]]>
if (!document.querySelector('meta[name="viewport"]')) {
    var meta = document.createElement('meta');
    meta.name = "viewport";
    meta.content = "width=device-width, initial-scale=1.0";
    document.getElementsByTagName('head')[0].appendChild(meta);
}
</script>
<?php
$document = new co_DOMDocument();
$document->
    add_area_tabnav()->
        push()->
        add_tabnav_upper()->
            ins_tabnav_record('bastille_manager_gui.php', gettext('Containers'))->
            ins_tabnav_record('bastille_manager_info.php', gettext('Information'))->
            ins_tabnav_record('bastille_manager_maintenance.php', gettext('Maintenance'));
$document->render();
?>
<form action="bastille_manager_gui.php" method="post" name="iform" id="iform"><table id="area_data"><tbody><tr><td id="area_data_frame">
<?php
    global $sphere_notifier;
if (!empty($errormsg)):
    print_error_box($errormsg);
endif;
if (!empty($savemsg)):
    print_info_box($savemsg);
endif;
if (!empty($input_errors)):
    print_input_errors($input_errors);
endif;
if (updatenotify_exists($sphere_notifier)):
    print_config_change_box();
endif;
?>
	<table class="area_data_settings">
		<colgroup>
			<col class="area_data_settings_col_tag">
			<col class="area_data_settings_col_data">
		</colgroup>
		<thead>
<?php
?>
		</thead>
		<tbody>
<?php
?>
       </tbody>
    </table>

    <div id="jail-toolbar">
    <input type="search" id="jail-filter" autocomplete="off" placeholder="<?=gtext('Filter jails...');?>" aria-label="<?=gtext('Filter jails');?>">
    <div id="refresh-controls" style="text-align: right; display: none; position: relative;">
        <span id="refresh-spinner" style="display: none;"></span>
        <button type="button" id="refresh-now" class="formbtn">Refresh</button>
        <select id="refresh-interval" class="formfld">
            <option value="5000">5s</option>
            <option value="10000">10s</option>
            <option value="30000" selected>30s</option>
            <option value="60000">60s</option>
            <option value="0">Manual</option>
        </select>
    </div>
    </div>

	<table class="area_data_selection" style="width: 100%; table-layout: fixed; border-collapse: collapse;">
		<colgroup>
			<col style="width:2%">
			<col style="width:3%">
			<col style="width:10%">
			<col style="width:4%">
			<col style="width:4%">
			<col style="width:4%">
			<col style="width:4%">
			<col style="width:12%">
			<col style="width:12%">
			<col style="width:7%">
			<col style="width:10%">
			<col style="width:8%">
			<col style="width:4%">
			<col style="width:4%">
			<col style="width:10%">
		</colgroup>
		<thead>
<?php
            html_separator2();
html_titleline2(gettext('Overview'), 15);
?>
			<tr>
				<th class="lhelc"><?=gtext('Select');?></th>
				<th class="lhell"><?=gtext('JID');?></th>
				<th class="lhell"><?=gtext('Name');?></th>
				<th class="lhell"><?=gtext('Boot');?></th>
				<th class="lhell"><?=gtext('Prio');?></th>
				<th class="lhell"><?=gtext('State');?></th>
				<th class="lhell"><?=gtext('Type');?></th>
				<th class="lhell"><?=gtext('IP Address');?></th>
				<th class="lhell"><?=gtext('Published Ports');?></th>
				<th class="lhell"><?=gtext('Release');?></th>
				<th class="lhell"><?=gtext('Tags');?></th>
				<th class="lhell"><?=gtext('Interface');?></th>
				<th class="lhell"><?=gtext('Active');?></th>
				<th class="lhell"><?=gtext('Template');?></th>
				<th class="lhebl"><?=gtext('Toolbox');?></th>
			</tr>
		</thead>
		<tbody>
<?php
            global $identifier;
foreach ($sphere_array as $sphere_record):
    $notificationmode = updatenotify_get_mode($sphere_notifier, $identifier);
    $notdirty = (UPDATENOTIFY_MODE_DIRTY != $notificationmode) && (UPDATENOTIFY_MODE_DIRTY_CONFIG != $notificationmode);
    $notprotected = !isset($sphere_record['protected']);
    ?>
				<tr data-jail="<?=htmlspecialchars($sphere_record['jailname']);?>">
					<td class="lcelc" data-label="<?=gtext('Select');?>">
<?php
                            if ($notdirty && $notprotected):
                                ?>
							<input type="checkbox" name="<?=$checkbox_member_name;?>[]" value="<?=$sphere_record['jailname'];?>" id="<?=$sphere_record['jailname'];?>"/>
<?php else:
    ?>
							<input type="checkbox" name="<?=$checkbox_member_name;?>[]" value="<?=$sphere_record['jailname'];?>" id="<?=$sphere_record['jailname'];?>" disabled="disabled"/>
<?php
endif;
    ?>
					</td>
					<td class="lcell" data-label="<?=gtext('JID');?>"><?=htmlspecialchars($sphere_record['id']);?>&nbsp;</td>
                    <td class="lcell" data-label="<?=gtext('Name');?>"><?=htmlspecialchars($sphere_record['name']);?>&nbsp;</td>
                    <td class="lcell" data-label="<?=gtext('Boot');?>"><?=htmlspecialchars($sphere_record['boot']);?>&nbsp;</td>
                    <td class="lcell" data-label="<?=gtext('Prio');?>"><?=htmlspecialchars($sphere_record['prio']);?>&nbsp;</td>
                    <td class="lcell" data-label="<?=gtext('State');?>"><?=htmlspecialchars($sphere_record['state']);?>&nbsp;</td>
                    <td class="lcell" data-label="<?=gtext('Type');?>"><?=htmlspecialchars($sphere_record['type']);?>&nbsp;</td>
                    <td class="lcell" data-label="<?=gtext('IP Address');?>"><?=htmlspecialchars($sphere_record['ip']);?>&nbsp;</td>
                    <td class="lcell" data-label="<?=gtext('Published Ports');?>"><?=htmlspecialchars($sphere_record['ports']);?>&nbsp;</td>
                    <td class="lcell" data-label="<?=gtext('Release');?>"><?=htmlspecialchars($sphere_record['rel']);?>&nbsp;</td>
                    <td class="lcell" data-label="<?=gtext('Tags');?>"><?=htmlspecialchars($sphere_record['tags']);?>&nbsp;</td>
                    <?php
                            $jname = $sphere_record['jailname'];
                            $jail_conf_file = "{$jail_dir}/{$jname}/jail.conf";
                            $jail_interface = bastille_get_jail_interface($jail_conf_file);
                    ?>
                    <td class="lcell" data-label="<?=gtext('Interface');?>"><?=htmlspecialchars($jail_interface);?>&nbsp;</td>
					<td class="lcell" data-label="<?=gtext('Active');?>"><img src="<?=$sphere_record['stat'];?>"></td>
					<td class="lcell" data-label="<?=gtext('Template');?>"><img src="<?=$sphere_record['logo'];?>"></td>
					<td class="lcebld" data-label="<?=gtext('Toolbox');?>">
						<table class="area_data_selection_toolbox"><tbody><tr>
							<td>
<?php
                if ($notdirty && $notprotected):
                    ?>
									<a href="<?=$sphere_scriptname_child;?>?jailname=<?=urlencode($sphere_record['jailname']);?>"><img src="<?=$img_path['mai'];?>" title="<?=$gt_record_mod;?>" alt="<?=$gt_record_mod;?>"  class="spin oneemhigh"/></a>
<?php else:
    if ($notprotected):
        ?>
										<img src="<?=$img_path['del'];?>" title="<?=$gt_record_del;?>" alt="<?=$gt_record_del;?>"/>
<?php else:
    ?>
										<img src="<?=$img_path['loc'];?>" title="<?=$gt_record_loc;?>" alt="<?=$gt_record_loc;?>"/>
<?php
endif;
endif;
    ?>
							</td>
							<td>
								<a href="bastille_manager_jconf.php?jailname=<?=urlencode($sphere_record['jailname']);?>"><img src="<?=$g_img['mod'];?>" title="<?=$gt_record_conf?>" alt="<?=$gt_record_conf?>"/></a>
							</td>
							<td>
								<a href="bastille_manager_info.php?uuid=<?=urlencode($sphere_record['jailname']);?>"><img src="<?=$g_img['inf'];?>" title="<?=$gt_record_inf?>" alt="<?=$gt_record_inf?>"/></a>
							</td>
						</tr></tbody></table>
					</td>
				</tr>
<?php
endforeach;
?>
		</tbody>
		<tfoot>
			<tr>
				<td class="lcenl" colspan="14"></td>
				<td class="lceadd">
					<a href="bastille_manager_add.php"><img src="<?=$img_path['add'];?>" title="<?=$gt_record_add;?>" border="0" alt="<?=$gt_record_add;?>" class="spin oneemhigh"/></a>
				</td>
			</tr>
		</tfoot>
	</table>
	<div id="jail-filter-empty"><?=gtext('No jails match the filter');?></div>
	<div id="submit">
		<input name="start_selected_jail" id="start_selected_jail" type="submit" class="formbtn" value="<?=$gt_selection_start;?>"/>
		<input name="stop_selected_jail" id="stop_selected_jail" type="submit" class="formbtn" value="<?=$gt_selection_stop;?>"/>
		<input name="restart_selected_jail" id="restart_selected_jail" type="submit" class="formbtn" value="<?=$gt_selection_restart;?>"/>
		<input name="autoboot_selected_jail" id="autoboot_selected_jail" type="submit" class="formbtn" value="<?=$gt_selection_autoboot;?>"/>
	</div>

<?php
    include 'formend.inc';
?>
</td></tr></tbody></table></form>
    <div id="web-terminal-modal">
            <div id="web-terminal-content">
                <div id="web-terminal-header">
                    <span id="web-terminal-title"></span>
                    <svg id="web-terminal-lock" viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-label="<?=gtext('Read only');?>"><title><?=gtext('Read only');?></title><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                    <img src="ext/bastille/images/info-ssl.svg" class="icon-svg ssl-help-icon"
                             title="MOZILLA_PKIX_ERROR_SELF_SIGNED_CERT Mozilla will display this initial warning, to fix it: Use the button “Open in New Tab” (Top right corner, in this window)" />
                    <div id="web-terminal-right-buttons">
                        <a href="#" id="web-terminal-settings" class="web-terminal-btn-text web-terminal-btn-borderless" title="<?=gtext('Terminal settings');?>">Aa</a>
                        <a href="#" id="web-terminal-size" class="web-terminal-btn-fullscreen web-terminal-btn-borderless"
                           data-title-on="<?=gtext('Restore size');?>" data-title-off="<?=gtext('Toggle size');?>" title="<?=gtext('Toggle size');?>">
                            <img id="web-terminal-size-icon" src="ext/bastille/images/expand-arrows-alt-solid.svg" class="web-terminal-header-icon web-terminal-header-icon-arrows" alt="" />
                        </a>
                        <a href="#" id="web-terminal-native-fullscreen" class="web-terminal-btn-fullscreen web-terminal-btn-borderless"
                           data-title-on="<?=gtext('Exit fullscreen');?>" data-title-off="<?=gtext('Fullscreen');?>" title="<?=gtext('Fullscreen');?>">
                            <img src="ext/bastille/images/fullscreen.svg" class="web-terminal-header-icon" alt="" />
                        </a>
                        <a href="#" id="web-terminal-popout" class="web-terminal-btn-open-tab">Open in New Tab</a>
                        <span id="web-terminal-close" style="cursor:pointer; font-weight:bold; font-size:1.3em;">&times;</span>
                    </div>
                </div>
                <div id="web-terminal-settings-panel">
                    <label for="web-terminal-font-size"><?=gtext('Font size');?></label>
                    <div class="web-terminal-row">
                        <select id="web-terminal-font-size" title="<?=gtext('Tip: Ctrl + mouse wheel over the terminal also changes it');?>">
                            <?php foreach (range(10, 24) as $size): ?>
                            <option value="<?=$size;?>"><?=$size;?> px</option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" id="web-terminal-font-reset" class="web-terminal-mini-btn" title="<?=gtext('Default size');?>">&#8634;</button>
                    </div>
                    <div class="web-terminal-hint"><?=gtext('Tip: Ctrl + mouse wheel over the terminal');?></div>
                    <label><?=gtext('Theme');?></label>
                    <input type="hidden" id="web-terminal-theme" value="dark" />
                    <div id="web-terminal-theme-toggle" role="group">
                        <button type="button" data-theme="auto" title="<?=gtext('Auto (system)');?>"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg></button>
                        <button type="button" data-theme="light" title="<?=gtext('Light');?>"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg></button>
                        <button type="button" data-theme="dark" title="<?=gtext('Dark');?>"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg></button>
                    </div>
                    <label for="web-terminal-palette"><?=gtext('Colors');?></label>
                    <select id="web-terminal-palette">
                        <?php foreach (BastilleTerminalPalettes::all() as $paletteId => $palette): ?>
                        <option value="<?=htmlspecialchars($paletteId);?>"><?=htmlspecialchars($palette['label']);?></option>
                        <?php endforeach; ?>
                    </select>
                    <label class="web-terminal-check" title="<?=gtext('Ignores the keyboard and paste in this terminal; it is a safeguard against slips, not a security barrier');?>">
                        <input type="checkbox" id="web-terminal-readonly" /> <?=gtext('Read only');?>
                    </label>
                </div>
                <div id="web-terminal-iframe-container">
                    <iframe id="web-terminal-iframe" src="about:blank"></iframe>
                </div>
            </div>
    </div>
<?php
include 'fend.inc';
?>