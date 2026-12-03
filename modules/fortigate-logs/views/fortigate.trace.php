<?php

/** @var CView $this */
/** @var array $data */

$page = (new CHtmlPage())->setTitle(_('FortiGate session trace'));
$back_url = (new CUrl('zabbix.php'))->setArgument('action', 'fortigate.traffic')->getUrl();
$page->addItem((new CButton('fgt-back-traffic', _('Back to Traffic Logs')))
	->addClass('button')
	->setAttribute('onclick', 'window.location.href = '.json_encode($back_url)));

$trace = $data['trace'];
$intervals = [];

foreach ($trace as $index => $entry) {
	$timestamp = (int) $entry['timestamp'];
	$start = $timestamp;
	$next_timestamp = isset($trace[$index + 1]) ? (int) $trace[$index + 1]['timestamp'] : $timestamp;
	$end = max($start, $next_timestamp);
	$duration = $end - $start;
	$intervals[] = [
		'entry' => $entry,
		'start' => $start,
		'end' => $end,
		'duration' => $duration
	];
}

$range_start = $intervals ? min(array_column($intervals, 'start')) : (int) $data['anchor'];
$range_end = $intervals ? max(array_column($intervals, 'end')) : $range_start;
if ($range_end <= $range_start) {
	$range_start -= 1;
	$range_end += 1;
}
$range = $range_end - $range_start;

$summary_fields = [
	_('FortiGate serial') => $data['serial'],
	_('VDOM') => $data['vdom'] !== '' ? $data['vdom'] : '—',
	_('Session ID') => $data['sessionid'],
	_('Selected log time') => $data['anchor'] > 0 ? zbx_date2str('Y-m-d H:i:s', $data['anchor']) : '—',
	_('Events') => (string) count($trace)
];
$summary = (new CDiv())->addClass('fgt-trace-summary');
foreach ($summary_fields as $label => $value) {
	$summary->addItem((new CDiv([
		(new CDiv($label))->addClass('fgt-trace-metric-label'),
		(new CDiv($value))->addClass('fgt-trace-metric-value')
	]))->addClass('fgt-trace-metric'));
}
$page->addItem($summary);

if ($data['error'] !== '') {
	$page->addItem(new CWarning($data['error']));
}

$page->addItem(new CTag('style', true, <<<'CSS'
	.fgt-trace-chart { margin-top: 0; max-height: 70vh; overflow: auto; }
	.fgt-trace-view { margin-top: 14px; }
	.fgt-trace-summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(145px, 1fr)); gap: 8px; margin: 12px 0 16px; }
	.fgt-trace-metric { min-width: 0; padding: 10px 12px; border: 1px solid rgba(128,128,128,.28); border-radius: var(--surface-border-radius, 4px); background: var(--trace-bg-color, inherit); }
	.fgt-trace-metric-label { color: var(--trace-muted-color, inherit); font-size: 11px; line-height: 1.4; }
	.fgt-trace-metric-value { margin-top: 4px; font-weight: 600; overflow-wrap: anywhere; }
	.fgt-trace-panel.trace-view { display: grid; block-size: auto; min-block-size: 0; grid-template-rows: auto 56px minmax(0, 1fr); border: 1px solid var(--trace-border-color, rgba(128,128,128,.28)); border-radius: var(--surface-border-radius, 4px); }
	.fgt-trace-panel .trace-view-header { min-height: 40px; }
	.fgt-trace-panel .trace-timeline { position: relative; min-width: 0; overflow: hidden; }
	.fgt-trace-panel .trace-overview { position: relative; height: 56px; }
	.fgt-trace-panel .trace-overview-bar { position: absolute; top: 14px; left: var(--trace-span-start); width: max(2px, var(--trace-span-width)); height: 14px; border-radius: 2px; background: var(--trace-span-color, #5794f2); opacity: .8; }
	.fgt-trace-panel .trace-view-container { max-height: 70vh; overflow: auto; }
	.fgt-trace-panel .trace-scroll { min-width: 680px; }
	.fgt-trace-panel .trace-body { display: flex; min-width: 680px; }
	.fgt-trace-panel .trace-tree { flex: 0 0 30%; min-width: 210px; grid-template-rows: 38px auto; }
	.fgt-trace-panel .trace-tree-header, .fgt-trace-panel .trace-time-header { min-height: 38px; }
	.fgt-trace-panel .fgt-trace-tree-rows, .fgt-trace-panel .fgt-trace-waterfall-rows { display: grid; grid-auto-rows: var(--trace-row-block-size, 64px); }
	.fgt-trace-panel .trace-tree-row { display: flex; flex-direction: column; justify-content: center; min-width: 0; padding: 5px 10px; border-bottom: 1px solid var(--trace-border-color, rgba(128,128,128,.18)); cursor: pointer; }
	.fgt-trace-panel .trace-tree-row:hover, .fgt-trace-panel .trace-tree-row:focus, .fgt-trace-panel .trace-tree-row.is-selected { background: rgba(128,128,128,.12); outline: none; }
	.fgt-trace-title { font-weight: 600; overflow-wrap: anywhere; }
	.fgt-trace-subtitle { display: grid; gap: 2px; margin-top: 3px; color: var(--trace-muted-color, inherit); font-size: 11px; line-height: 1.25; overflow-wrap: anywhere; }
	.fgt-trace-panel .trace-time { grid-template-rows: 38px minmax(0, 1fr); }
	.fgt-trace-panel .trace-time-header { position: sticky; top: 0; z-index: 2; background: var(--trace-bg-color, inherit); }
	.fgt-trace-panel .trace-waterfall { position: relative; overflow: hidden; padding: 0 11px; background: var(--trace-bg-color, inherit); }
	.fgt-trace-panel .trace-waterfall-row { position: relative; min-height: var(--trace-row-block-size, 64px); border-bottom: 1px solid var(--trace-border-color, rgba(128,128,128,.18)); cursor: pointer; }
	.fgt-trace-panel .trace-span-bar { position: absolute; left: var(--trace-span-start); width: max(4px, var(--trace-span-width)); height: 12px; border-radius: 3px; background: var(--trace-span-color, #5794f2); }
	.fgt-trace-panel .trace-span-bar.is-forward { top: 12px; }
	.fgt-trace-panel .trace-span-bar.is-reverse { top: 38px; opacity: .72; background-image: repeating-linear-gradient(135deg, transparent 0 5px, rgba(255,255,255,.55) 5px 7px); }
	.fgt-trace-panel .trace-span-bar.is-failure { --trace-span-color: #e02f44; opacity: 1; }
	.fgt-trace-panel .trace-overview-bar.is-denied { --trace-span-color: #e02f44; }
	.fgt-trace-panel .trace-overview-bar.is-error { --trace-span-color: #ff9830; }
	.fgt-trace-panel .trace-overview-bar.is-success { --trace-span-color: #56a64b; }
	.fgt-trace-panel .trace-span-bar.is-denied { --trace-span-color: #e02f44; }
	.fgt-trace-panel .trace-span-bar.is-error { --trace-span-color: #ff9830; }
	.fgt-trace-panel .trace-span-bar.is-success { --trace-span-color: #56a64b; }
	.fgt-trace-panel .trace-span-bar.is-reverse.is-failure { --trace-span-color: #e02f44; }
	.fgt-trace-panel .trace-time-tick { --trace-tick-position: var(--fgt-tick-position); }
	.fgt-trace-panel .trace-grid-line { --trace-grid-line-position: var(--fgt-tick-position); }
	.fgt-trace-panel .trace-event-marker { --trace-marker-border-color: #5794f2; --trace-marker-bg-color: var(--trace-bg-color, #2b2b2b); }
	.fgt-trace-panel .trace-event-marker { position: absolute; left: var(--trace-event-position); width: 10px; height: 10px; border: 2px solid var(--trace-marker-border-color); border-radius: 50%; background: var(--trace-marker-bg-color); }
	.fgt-trace-panel .trace-event-marker.is-forward { top: 12px; }
	.fgt-trace-panel .trace-event-marker.is-reverse { top: 38px; }
	.fgt-trace-panel .trace-event-marker.is-denied { --trace-marker-border-color: #e02f44; }
	.fgt-trace-panel .trace-event-marker.is-error { --trace-marker-border-color: #ff9830; }
	.fgt-trace-panel .trace-event-marker.is-success { --trace-marker-border-color: #56a64b; }
	.fgt-trace-panel .trace-event-marker.is-failure { --trace-marker-border-color: #e02f44; }
	.fgt-trace-panel .trace-time-tick > span { top: 4px; }
	.fgt-trace-panel .trace-waterfall-row:hover, .fgt-trace-panel .trace-waterfall-row:focus, .fgt-trace-panel .trace-waterfall-row.is-selected { background: rgba(128,128,128,.12); outline: none; }
	.fgt-trace-legend { display: flex; flex-wrap: wrap; gap: 14px; margin: 10px 0; color: var(--trace-muted-color, inherit); font-size: 11px; }
	.fgt-trace-legend-denied::before, .fgt-trace-legend-success::before { content: ""; display: inline-block; width: 9px; height: 9px; margin-right: 5px; border-radius: 2px; }
	.fgt-trace-legend-denied::before { background: #e02f44; }
	.fgt-trace-legend-success::before { background: #56a64b; }
	.fgt-trace-empty { margin: 16px 0; }
	@media (max-width: 1100px) { .fgt-trace-chart { max-height: 70vh; } }
	.fgt-log-overlay[hidden] { display: none; }
	.fgt-log-overlay:not([hidden]) { position: fixed; inset: 0; z-index: 1200; display: flex; justify-content: flex-end; background: rgba(0,0,0,.38); }
	.fgt-log-panel { position: relative; box-sizing: border-box; width: min(580px, 92vw); height: 100%; overflow-y: auto; padding: 16px; }
	.fgt-log-panel-header { display: flex; align-items: center; justify-content: space-between; position: sticky; top: -16px; z-index: 1; padding: 12px 0; background: inherit; }
	#fgt-trace-close { box-sizing: border-box; width: 32px; min-width: 32px; height: 32px; padding: 0; }
	#fgt-trace-close::before { display: inline-block; width: 12px; height: 12px; font-size: 12px !important; line-height: 12px; }
	.fgt-log-section { border-bottom: 1px solid rgba(128,128,128,.25); }
	.fgt-log-group-toggle { display: flex; align-items: center; gap: 8px; width: 100%; min-height: 34px; padding: 6px 8px; border: 0; background: rgba(128,128,128,.16); color: inherit; text-align: left; cursor: pointer; }
	.fgt-log-group-icon { display: inline-flex; width: 13px; height: 13px; align-items: center; justify-content: center; border-radius: 2px; background: rgba(128,128,128,.5); font-size: 12px; font-weight: 700; line-height: 1; }
	.fgt-log-group-body { padding: 8px 6px; }
	.fgt-log-pair { display: grid; grid-template-columns: minmax(145px, 44%) minmax(0, 1fr); gap: 12px; padding: 5px 8px; }
	.fgt-log-key { color: var(--font-alt-color, #999); }
	.fgt-log-value { overflow-wrap: anywhere; white-space: pre-wrap; }
CSS
));

$trace_details = [];
$field_groups = [
	_('General') => ['date', 'time', 'devname', 'devid', 'vd', 'type', 'subtype', 'logid', 'eventtime', 'tz'],
	_('Security') => ['level'],
	_('Source') => ['user', 'srcip', 'srcport', 'srcintf', 'srcintfrole', 'srccountry'],
	_('Destination') => ['dstip', 'dstport', 'dstintf', 'dstintfrole', 'dstcountry'],
	_('Action and policy') => ['action', 'policyid', 'policyname', 'policytype', 'service', 'proto', 'trandisp', 'transip', 'transport'],
	_('Session and traffic') => ['sessionid', 'duration', 'sentbyte', 'rcvdbyte', 'sentpkt', 'rcvdpkt']
];

foreach ($intervals as $index => $interval) {
	$fields = $interval['entry']['fields'];
	$groups = [];
	$remaining = $fields;
	foreach ($field_groups as $group_name => $keys) {
		$group = [];
		foreach ($keys as $key) {
			if (array_key_exists($key, $remaining)) {
				$group[$key] = $remaining[$key];
				unset($remaining[$key]);
			}
		}
		if ($group) {
			$groups[$group_name] = $group;
		}
	}
	if ($remaining) {
		$groups[_('Other attributes')] = $remaining;
	}
	$trace_details[$index] = ['groups' => $groups];
}

$details_panel = (new CDiv())
	->setId('fgt-trace-overlay')
	->addClass('fgt-log-overlay')
	->setAttribute('hidden', 'hidden')
	->addItem((new CDiv())
		->addClass('fgt-log-panel')
		->addClass('overlay-dialogue')
		->addItem((new CDiv([
			new CTag('strong', true, _('Log details')),
			(new CButtonIcon(ZBX_ICON_CLOSE))->setId('fgt-trace-close')->setAttribute('aria-label', _('Close'))
		]))->addClass('fgt-log-panel-header')->addClass('overlay-dialogue-header'))
		->addItem((new CDiv())->setId('fgt-trace-groups')->addClass('fgt-log-groups')));
$page->addItem($details_panel);

$chart = (new CDiv())->addClass('trace-view-container');
$scroll = (new CDiv())->addClass('trace-scroll');
$body = (new CDiv())->addClass('trace-body');
$tree = (new CDiv())->addClass('trace-tree');
$tree->addItem((new CDiv(_('Event / endpoints')))->addClass('trace-tree-header'));
$tree_rows = (new CDiv())->addClass('fgt-trace-tree-rows');
$time_panel = (new CDiv())->addClass('trace-time');
$track_header = (new CDiv())->addClass('trace-time-header');
foreach ([0, 25, 50, 75, 100] as $percent) {
	$tick_time = $range_start + (int) round($range * $percent / 100);
	$track_header->addItem((new CDiv(new CTag('span', true, zbx_date2str('H:i:s', $tick_time))))
		->addClass('trace-time-tick')
		->setAttribute('style', '--fgt-tick-position: '.$percent.'%;'));
}
$waterfall = (new CDiv())->addClass('trace-waterfall');
foreach ([0, 25, 50, 75, 100] as $percent) {
	$waterfall->addItem((new CDiv())->addClass('trace-grid-line')
		->setAttribute('style', '--fgt-tick-position: '.$percent.'%;'));
}
$waterfall_rows = (new CDiv())->addClass('fgt-trace-waterfall-rows');
$overview = (new CDiv())->addClass('trace-overview');

foreach ($intervals as $index => $interval) {
	$fields = $interval['entry']['fields'];
	$start_percent = max(0, min(100, ($interval['start'] - $range_start) / $range * 100));
	$width_percent = max(0.5, min(100 - $start_percent, ($interval['end'] - $interval['start']) / $range * 100));
	if ($interval['duration'] === 0) {
		$start_percent = max(0, min(99.5, ($interval['start'] - $range_start) / $range * 100 - 0.25));
	}
	$source = trim(($fields['srcip'] ?? '').(isset($fields['srcport']) ? ':'.$fields['srcport'] : ''), ':');
	$destination = trim(($fields['dstip'] ?? '').(isset($fields['dstport']) ? ':'.$fields['dstport'] : ''), ':');
	$endpoints = trim($source.' → '.$destination, ' →');
	$sent_bytes = max(0, (int) ($fields['sentbyte'] ?? 0));
	$received_bytes = max(0, (int) ($fields['rcvdbyte'] ?? 0));
	$protocol = strtolower((string) ($fields['proto'] ?? ''));
	$service_name = strtolower((string) ($fields['service'] ?? ''));
	$destination_port = (int) ($fields['dstport'] ?? 0);
	$is_tcp = in_array($protocol, ['6', 'tcp'], true);
	$udp_response_services = ['dns', 'ntp', 'snmp', 'dhcp', 'radius', 'quic', 'sip'];
	$udp_response_ports = [53, 67, 68, 123, 161, 1812, 1813, 443, 5060, 5061];
	$expects_response = $is_tcp || (
		in_array($protocol, ['17', 'udp'], true)
		&& (in_array($service_name, $udp_response_services, true)
			|| in_array($destination_port, $udp_response_ports, true))
	);
	$response_missing = $expects_response && $sent_bytes > 0 && $received_bytes === 0;
	$action = strtolower((string) ($fields['action'] ?? 'event'));
	$bar_class = str_contains($action, 'deny') || str_contains($action, 'block') ? 'is-denied'
		: (str_contains($action, 'error') || str_contains($action, 'fail') ? 'is-error'
		: (in_array($action, ['accept', 'close', 'server-rst', 'client-rst'], true) ? 'is-success' : ''));
	$service = trim(($fields['service'] ?? '').(isset($fields['proto']) ? ' · proto '.$fields['proto'] : ''));
	$event_title = trim(($fields['subtype'] ?? $fields['type'] ?? _('Traffic')).' · '.$action, ' ·');
	$tooltip = zbx_date2str('Y-m-d H:i:s', $interval['start']).' – '.zbx_date2str('Y-m-d H:i:s', $interval['end'])
		.($interval['duration'] > 0 ? ' ('.$interval['duration'].' s)' : '');
	$meta = (new CDiv())
		->addItem((new CDiv($event_title))->addClass('fgt-trace-title'))
		->addItem((new CDiv([
			(new CDiv(_('Forward').': '.($endpoints !== '' ? $endpoints : '—')
				.($sent_bytes > 0 ? ' · '.number_format($sent_bytes, 0, '.', ',').' bytes' : ''))),
			...($received_bytes > 0
				? [(new CDiv(_('Return').': '.($destination !== '' ? $destination.' → '.$source : '—')
					.' · '.number_format($received_bytes, 0, '.', ',').' bytes'))]
				: ($response_missing ? [(new CDiv(_('Return').': no response'))] : []))
		]))->addClass('fgt-trace-subtitle'));
	$tree_rows->addItem((new CDiv($meta))
		->addClass('trace-tree-row fgt-trace-row')
		->setAttribute('data-trace-index', (string) $index)
		->setAttribute('role', 'button')
		->setAttribute('tabindex', '0')
		->setAttribute('aria-label', _('Open log details')));

	$waterfall_row = (new CDiv())
		->addClass('trace-waterfall-row fgt-trace-row')
		->setAttribute('data-trace-index', (string) $index)
		->setAttribute('role', 'button')
		->setAttribute('tabindex', '0')
		->setAttribute('aria-label', _('Open log details'));
	if ($interval['duration'] > 0) {
		$bar_style = '--trace-span-start: '.$start_percent.'%; --trace-span-width: '.$width_percent.'%;';
		$waterfall_row->addItem((new CDiv())
			->addClass('trace-span-bar is-forward'.($bar_class !== '' ? ' '.$bar_class : ''))
			->setAttribute('style', $bar_style)
			->setAttribute('title', _('Forward').': '.$source.' → '.$destination.' · '.number_format($sent_bytes, 0, '.', ',').' bytes; '.$tooltip)
			->setAttribute('aria-label', _('Forward traffic')));
		if ($received_bytes > 0 || $response_missing) {
			$waterfall_row->addItem((new CDiv())
				->addClass('trace-span-bar is-reverse'.($response_missing ? ' is-failure' : '')
					.($bar_class !== '' ? ' '.$bar_class : ''))
				->setAttribute('style', $bar_style)
				->setAttribute('title', _('Return').': '.$destination.' → '.$source
					.($response_missing ? ' · no response detected' : ' · '.number_format($received_bytes, 0, '.', ',').' bytes')
					.'; '.$tooltip)
				->setAttribute('aria-label', $response_missing ? _('Expected response missing') : _('Return traffic')));
		}
		$overview->addItem((new CDiv())
			->addClass('trace-overview-bar'.($bar_class !== '' ? ' '.$bar_class : ''))
			->setAttribute('style', '--trace-span-start: '.$start_percent.'%; --trace-span-width: '.$width_percent.'%;')
			->setAttribute('title', $tooltip));
	}
	else {
		$waterfall_row->addItem((new CDiv())
			->addClass('trace-event-marker is-forward'.($bar_class !== '' ? ' '.$bar_class : ''))
			->setAttribute('style', '--trace-event-position: '.$start_percent.'%;')
			->setAttribute('title', $tooltip)
			->setAttribute('aria-label', $tooltip));
		if ($response_missing) {
			$waterfall_row->addItem((new CDiv())
				->addClass('trace-event-marker is-reverse is-failure')
				->setAttribute('style', '--trace-event-position: '.$start_percent.'%;')
				->setAttribute('title', _('No response detected for a request/response service'))
				->setAttribute('aria-label', _('Expected response missing')));
		}
	}
	$waterfall_rows->addItem($waterfall_row);
}

$tree->addItem($tree_rows);
$time_panel->addItem($track_header)->addItem($waterfall->addItem($waterfall_rows));
$body->addItem($tree)->addItem($time_panel);
$scroll->addItem($body);
$chart->addItem($scroll);

if (!$trace) {
	$page->addItem((new CWarning(_('No traffic logs found for this FortiGate session.')))->addClass('fgt-trace-empty'));
}
else {
	$page->addItem((new CDiv([
		(new CTag('span', true, _('Session duration'))),
		(new CTag('span', true, _('Denied / failed')))->addClass('fgt-trace-legend-denied'),
		(new CTag('span', true, _('Accepted / closed')))->addClass('fgt-trace-legend-success')
	]))->addClass('fgt-trace-legend'));
	$trace_id = _('Trace ID: ').$data['serial'].' / '.($data['vdom'] !== '' ? $data['vdom'].' / ' : '').$data['sessionid'];
	$trace_panel = (new CDiv([
		(new CDiv([
			(new CDiv((new CDiv($trace_id))->addClass('trace-id')))->addClass('trace-view-header-info')
		]))->addClass('trace-view-header'),
		(new CDiv($overview))->addClass('trace-timeline'),
		$chart
	]))->addClass('trace-view')->addClass('fgt-trace-panel');
	$page->addItem((new CDiv($trace_panel))->addClass('fgt-trace-view'));
}

$page->addItem(new CTag('p', true,
	_('Each bar represents the duration reported by a FortiGate traffic log; point events appear as markers. This is a session timeline built from logs, not packet capture or distributed tracing spans.')
));

$trace_details_js = '(function() {
	const records = '.zbx_jsvalue($trace_details).';
	const workspace = document.querySelector(".fgt-trace-view");
	const overlay = document.getElementById("fgt-trace-overlay");
	const closeButton = document.getElementById("fgt-trace-close");
	const groups = document.getElementById("fgt-trace-groups");
	if (!workspace || !overlay || !closeButton || !groups) return;

	const openRecord = function(index) {
		const record = records[index];
		if (!record) return;
		groups.replaceChildren();
		Object.entries(record.groups).forEach(function(entry) {
			const section = document.createElement("section");
			section.className = "fgt-log-section";
			const toggle = document.createElement("button");
			toggle.type = "button";
			toggle.className = "fgt-log-group-toggle";
			toggle.setAttribute("aria-expanded", "true");
			const icon = document.createElement("span");
			icon.className = "fgt-log-group-icon";
			icon.textContent = "−";
			const title = document.createElement("span");
			title.textContent = entry[0];
			toggle.append(icon, title);
			const content = document.createElement("div");
			content.className = "fgt-log-group-body";
			Object.entries(entry[1]).forEach(function(field) {
				const row = document.createElement("div");
				row.className = "fgt-log-pair";
				const key = document.createElement("span");
				key.className = "fgt-log-key";
				key.textContent = field[0];
				const value = document.createElement("span");
				value.className = "fgt-log-value";
				value.textContent = field[1] === null || typeof field[1] === "undefined" ? "" : String(field[1]);
				row.append(key, value);
				content.append(row);
			});
			toggle.addEventListener("click", function() {
				const expanded = toggle.getAttribute("aria-expanded") === "true";
				toggle.setAttribute("aria-expanded", expanded ? "false" : "true");
				content.hidden = expanded;
				icon.textContent = expanded ? "+" : "−";
			});
			section.append(toggle, content);
			groups.append(section);
		});
		overlay.hidden = false;
		closeButton.focus();
	};
	const selectRecord = function(row) {
		workspace.querySelectorAll(".fgt-trace-row.is-selected").forEach(function(selected) {
			selected.classList.remove("is-selected");
		});
		workspace.querySelectorAll(".fgt-trace-row[data-trace-index=\"" + row.dataset.traceIndex + "\"]").forEach(function(matchingRow) {
			matchingRow.classList.add("is-selected");
		});
		openRecord(row.dataset.traceIndex);
	};
	workspace.addEventListener("click", function(event) {
		const row = event.target.closest(".fgt-trace-row");
		if (row) {
			selectRecord(row);
		}
	});
	workspace.addEventListener("keydown", function(event) {
		const row = event.target.closest(".fgt-trace-row");
		if (row && (event.key === "Enter" || event.key === " ")) {
			event.preventDefault();
			selectRecord(row);
		}
	});
	const close = function() { overlay.hidden = true; };
	closeButton.addEventListener("click", close);
	overlay.addEventListener("click", function(event) { if (event.target === overlay) close(); });
	document.addEventListener("keydown", function(event) { if (event.key === "Escape" && !overlay.hidden) close(); });
})();';
zbx_add_post_js($trace_details_js);

$page->show();
