<?php

/** @var CView $this */
/** @var array $data */

$page = (new CHtmlPage())->setTitle(_('FortiGate session trace'));
$back_url = (new CUrl('zabbix.php'))->setArgument('action', 'fortigate.traffic')->getUrl();
$page->addItem((new CLink(_('Back to Traffic Logs'), $back_url))->addClass('btn-alt'));

$trace = $data['trace'];
$intervals = [];
foreach ($trace as $entry) {
	$fields = $entry['fields'];
	$timestamp = (int) $entry['timestamp'];
	$duration = max(0, (int) ($fields['duration'] ?? 0));
	$end = $timestamp;
	$start = $duration > 0 ? $end - $duration : $timestamp;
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
	.fgt-trace-metric { min-width: 0; padding: 10px 12px; border: 1px solid rgba(128,128,128,.28); border-radius: 4px; background: var(--table-bg-color, var(--body-bg-color, transparent)); }
	.fgt-trace-metric-label { color: var(--font-alt-color, inherit); font-size: 11px; line-height: 1.4; }
	.fgt-trace-metric-value { margin-top: 4px; font-weight: 600; overflow-wrap: anywhere; }
	.fgt-trace-panel { min-width: 0; overflow: hidden; border: 1px solid rgba(128,128,128,.28); border-radius: 4px; background: var(--body-bg-color, transparent); }
	.fgt-trace-panel-header { display: flex; min-height: 40px; align-items: center; padding: 8px 12px; border-bottom: 1px solid rgba(128,128,128,.24); font-weight: 600; }
	.fgt-trace-axis, .fgt-trace-row { display: grid; grid-template-columns: minmax(210px, 30%) minmax(420px, 1fr); min-width: 680px; }
	.fgt-trace-axis { position: sticky; top: 0; z-index: 1; background: var(--body-bg-color, transparent); border-bottom: 1px solid rgba(128,128,128,.24); }
	.fgt-trace-axis-label { padding: 8px 10px; color: var(--font-alt-color, inherit); font-size: 11px; }
	.fgt-trace-axis > .fgt-trace-axis-label:first-child, .fgt-trace-meta { background: var(--table-bg-color, var(--body-bg-color, transparent)); }
	.fgt-trace-axis-scale { position: relative; min-height: 36px; }
	.fgt-trace-row { min-height: 52px; border-bottom: 1px solid rgba(128,128,128,.18); }
	.fgt-trace-row { cursor: pointer; }
	.fgt-trace-row:hover, .fgt-trace-row:focus, .fgt-trace-row.is-selected { background: rgba(128,128,128,.12); outline: none; }
	.fgt-trace-meta { padding: 7px 10px; min-width: 0; }
	.fgt-trace-title { font-weight: 600; overflow-wrap: anywhere; }
	.fgt-trace-subtitle { margin-top: 3px; color: var(--font-alt-color, inherit); font-size: 11px; overflow-wrap: anywhere; }
	.fgt-trace-track { position: relative; margin: 0 10px; min-height: 52px; background-image: linear-gradient(to right, transparent calc(25% - 1px), rgba(128,128,128,.18) 25%, transparent calc(25% + 1px), transparent calc(50% - 1px), rgba(128,128,128,.18) 50%, transparent calc(50% + 1px), transparent calc(75% - 1px), rgba(128,128,128,.18) 75%, transparent calc(75% + 1px)); }
	.fgt-trace-bar { position: absolute; top: 17px; height: 18px; min-width: 4px; border-radius: 3px; background: #5794f2; box-shadow: inset 0 0 0 1px #8ab4f8; }
	.fgt-trace-bar.is-denied { background: #e02f44; box-shadow: inset 0 0 0 1px #ff7383; }
	.fgt-trace-bar.is-error { background: #ff9830; box-shadow: inset 0 0 0 1px #ffc266; }
	.fgt-trace-bar.is-success { background: #56a64b; box-shadow: inset 0 0 0 1px #8bd480; }
	.fgt-trace-time-label { position: absolute; top: 12px; color: var(--font-alt-color, inherit); font-size: 10px; white-space: nowrap; transform: translateX(-50%); }
	.fgt-trace-legend { display: flex; flex-wrap: wrap; gap: 14px; margin: 10px 0; color: var(--font-alt-color, inherit); font-size: 11px; }
	.fgt-trace-legend-denied::before, .fgt-trace-legend-success::before { content: ""; display: inline-block; width: 9px; height: 9px; margin-right: 5px; border-radius: 2px; }
	.fgt-trace-legend-denied::before { background: #e02f44; }
	.fgt-trace-legend-success::before { background: #56a64b; }
	.fgt-trace-empty { margin: 16px 0; }
	@media (max-width: 1100px) { .fgt-trace-chart { max-height: 70vh; } }
	.fgt-log-overlay[hidden] { display: none; }
	.fgt-log-overlay:not([hidden]) { position: fixed; inset: 0; z-index: 1200; display: flex; justify-content: flex-end; background: rgba(0,0,0,.38); }
	.fgt-log-panel { position: relative; box-sizing: border-box; width: min(580px, 92vw); height: 100%; overflow-y: auto; padding: 16px; background: var(--body-bg-color, #fff); }
	.fgt-log-panel-header { display: flex; align-items: center; justify-content: space-between; position: sticky; top: -16px; z-index: 1; padding: 12px 0; background: var(--body-bg-color, #fff); }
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

$chart = (new CDiv())->addClass('fgt-trace-chart');
$axis = (new CDiv())->addClass('fgt-trace-axis');
$axis->addItem((new CDiv(_('Event / endpoints')))->addClass('fgt-trace-axis-label'));
$track_header = (new CDiv())->addClass('fgt-trace-axis-label')->addClass('fgt-trace-axis-scale');
foreach ([0, 25, 50, 75, 100] as $percent) {
	$time = $range_start + (int) round($range * $percent / 100);
	$track_header->addItem((new CTag('span', true, zbx_date2str('H:i:s', $time)))
		->addClass('fgt-trace-time-label')
		->setAttribute('style', 'left: '.$percent.'%;'));
}
$axis->addItem($track_header);
$chart->addItem($axis);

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
		->addItem((new CDiv(($endpoints !== '' ? $endpoints : '—').($service !== '' ? ' · '.$service : '')))
			->addClass('fgt-trace-subtitle'))
		->addClass('fgt-trace-meta');
	$track = (new CDiv())->addClass('fgt-trace-track');
	$track->addItem((new CDiv())
		->addClass('fgt-trace-bar'.($bar_class !== '' ? ' '.$bar_class : ''))
		->setAttribute('style', 'left: '.$start_percent.'%; width: '.$width_percent.'%;')
		->setAttribute('title', $tooltip)
		->setAttribute('aria-label', $tooltip));
	$chart->addItem((new CDiv())
		->addClass('fgt-trace-row')
		->setAttribute('data-trace-index', (string) $index)
		->setAttribute('role', 'button')
		->setAttribute('tabindex', '0')
		->setAttribute('aria-label', _('Open log details'))
		->addItem($meta)
		->addItem($track));
}

if (!$trace) {
	$page->addItem((new CWarning(_('No traffic logs found for this FortiGate session.')))->addClass('fgt-trace-empty'));
}
else {
	$page->addItem((new CDiv([
		(new CTag('span', true, _('Session duration'))),
		(new CTag('span', true, _('Denied / failed')))->addClass('fgt-trace-legend-denied'),
		(new CTag('span', true, _('Accepted / closed')))->addClass('fgt-trace-legend-success')
	]))->addClass('fgt-trace-legend'));
	$trace_panel = (new CDiv([
		(new CDiv(_('Trace ID: ').$data['serial'].' / '.($data['vdom'] !== '' ? $data['vdom'].' / ' : '').$data['sessionid']))
			->addClass('fgt-trace-panel-header'),
		$chart
	]))->addClass('fgt-trace-panel');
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
	workspace.addEventListener("click", function(event) {
		const row = event.target.closest(".fgt-trace-row");
		if (row) {
			workspace.querySelectorAll(".is-selected").forEach(function(selected) { selected.classList.remove("is-selected"); });
			row.classList.add("is-selected");
			openRecord(row.dataset.traceIndex);
		}
	});
	workspace.addEventListener("keydown", function(event) {
		const row = event.target.closest(".fgt-trace-row");
		if (row && (event.key === "Enter" || event.key === " ")) {
			event.preventDefault();
			workspace.querySelectorAll(".is-selected").forEach(function(selected) { selected.classList.remove("is-selected"); });
			row.classList.add("is-selected");
			openRecord(row.dataset.traceIndex);
		}
	});
	const close = function() { overlay.hidden = true; };
	closeButton.addEventListener("click", close);
	overlay.addEventListener("click", function(event) { if (event.target === overlay) close(); });
	document.addEventListener("keydown", function(event) { if (event.key === "Escape" && !overlay.hidden) close(); });
})();';
zbx_add_post_js($trace_details_js);

$page->show();
