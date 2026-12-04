<?php

/** @var CView $this */
/** @var array $data */

$page = (new CHtmlPage())->setTitle(\Modules\FortigateLogs\Translator::text('FortiGate session trace'));
$back_url = (new CUrl('zabbix.php'))->setArgument('action', 'fortigate.traffic')->getUrl();
$page->addItem((new CButton('fgt-back-traffic', \Modules\FortigateLogs\Translator::text('Back to Traffic Logs')))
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
$session_range = max(1, $range_end - $range_start);
$padding = max(1, (int) ceil($session_range * 0.05));
$range_start -= $padding;
$range_end += $padding;
$range = $range_end - $range_start;

$summary_fields = [
	\Modules\FortigateLogs\Translator::text('FortiGate serial') => $data['serial'],
	\Modules\FortigateLogs\Translator::text('VDOM') => $data['vdom'] !== '' ? $data['vdom'] : '—',
	\Modules\FortigateLogs\Translator::text('Session ID') => $data['sessionid'],
	\Modules\FortigateLogs\Translator::text('Selected log time') => $data['anchor'] > 0 ? zbx_date2str('Y-m-d H:i:s', $data['anchor']) : '—',
	\Modules\FortigateLogs\Translator::text('Events') => (string) count($trace)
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
	.fgt-trace-panel.trace-view { --trace-row-block-size: 80px; display: grid; block-size: auto; min-block-size: 0; grid-template-rows: auto 56px minmax(0, 1fr); border: 1px solid var(--trace-border-color, rgba(128,128,128,.28)); border-radius: var(--surface-border-radius, 4px); }
	.fgt-trace-panel .trace-view-header { min-height: 40px; }
	.fgt-trace-panel .trace-timeline { position: relative; min-width: 0; overflow: hidden; }
	.fgt-trace-panel .trace-overview { position: relative; box-sizing: border-box; width: 80%; height: 56px; margin: 0 auto; }
	.fgt-trace-panel .trace-overview-bar { position: absolute; z-index: 1; top: 14px; left: calc(var(--trace-span-start) + 2px); width: max(2px, calc(var(--trace-span-width) - 4px)); height: 14px; border-radius: 999px; background: var(--trace-span-color, #5794f2); opacity: .8; cursor: pointer; }
	.fgt-trace-panel .trace-overview-marker { position: absolute; z-index: 2; top: 16px; left: var(--trace-event-position); width: 10px; height: 10px; border: 2px solid #5794f2; border-radius: 50%; background: var(--trace-bg-color, #2b2b2b); cursor: pointer; }
	.fgt-trace-panel .trace-overview-marker.is-denied, .fgt-trace-panel .trace-overview-marker.is-failure { border-color: #e02f44; }
	.fgt-trace-panel .trace-overview-marker.is-error { border-color: #ff9830; }
	.fgt-trace-panel .trace-overview-marker.is-success { border-color: #56a64b; }
	.fgt-trace-panel .trace-overview-bar:focus, .fgt-trace-panel .trace-overview-marker:focus { outline: 2px solid currentColor; outline-offset: 2px; }
	.fgt-trace-panel .trace-view-container { height: auto; max-height: none; overflow: visible; }
	.fgt-trace-panel .trace-scroll { width: 100%; min-width: 0; }
	.fgt-trace-panel .trace-body { display: flex; width: 100%; min-width: 0; }
	.fgt-trace-panel .trace-tree { flex: 0 0 30%; min-width: 0; max-width: 340px; grid-template-rows: 38px auto; }
	.fgt-trace-panel .trace-tree-header, .fgt-trace-panel .trace-time-header { min-height: 38px; }
	.fgt-trace-panel .trace-time { flex: 1 1 0; min-width: 0; }
	.fgt-trace-panel .fgt-trace-tree-rows, .fgt-trace-panel .fgt-trace-waterfall-rows { display: grid; grid-auto-rows: var(--trace-row-block-size); }
	.fgt-trace-panel .trace-tree-row { display: flex; flex-direction: column; justify-content: center; min-width: 0; padding: 5px 10px; border-bottom: 1px solid var(--trace-border-color, rgba(128,128,128,.18)); cursor: pointer; }
	.fgt-trace-panel .trace-tree-row:hover, .fgt-trace-panel .trace-tree-row:focus, .fgt-trace-panel .trace-tree-row.is-selected { background: rgba(128,128,128,.12); outline: none; }
	.fgt-trace-title { min-width: 0; overflow: hidden; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
	.fgt-trace-subtitle { display: grid; min-width: 0; gap: 2px; margin-top: 3px; color: var(--trace-muted-color, inherit); font-size: 11px; line-height: 1.25; }
	.fgt-trace-subtitle > div { min-width: 0; overflow-wrap: anywhere; white-space: normal; }
	.fgt-trace-panel .trace-time { grid-template-rows: 38px minmax(0, 1fr); }
	.fgt-trace-panel .trace-time-header { position: sticky; top: 0; z-index: 2; width: 100%; min-width: 0; overflow: hidden; background: var(--trace-bg-color, inherit); }
	.fgt-trace-panel .trace-waterfall { position: relative; overflow: hidden; padding: 0 11px; background: var(--trace-bg-color, inherit); }
	.fgt-trace-panel .trace-waterfall-row { position: relative; min-height: var(--trace-row-block-size, 64px); border-bottom: 1px solid var(--trace-border-color, rgba(128,128,128,.18)); cursor: pointer; }
	.fgt-trace-panel .trace-span-bar { position: absolute; left: var(--trace-span-start); width: max(4px, var(--trace-span-width)); height: 12px; border-radius: 999px; background: var(--trace-span-color, #5794f2); }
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
	.fgt-trace-panel .trace-time-tick { --trace-tick-position: var(--fgt-tick-position); min-width: 0; max-width: 100%; }
	.fgt-trace-panel .trace-time-tick > span { max-width: 100%; overflow: hidden; white-space: nowrap; }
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
	.fgt-trace-legend { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; margin: 10px 0; color: var(--trace-muted-color, inherit); font-size: 11px; }
	.fgt-trace-legend-item { display: inline-flex; align-items: center; gap: 6px; }
	.fgt-trace-legend-icon { display: inline-block; width: 18px; height: 8px; flex: 0 0 18px; border-radius: 999px; background: #5794f2; }
	.fgt-trace-legend-icon-return, .fgt-trace-legend-icon-no-response { background-image: repeating-linear-gradient(135deg, transparent 0 5px, rgba(255,255,255,.75) 5px 7px); }
	.fgt-trace-legend-icon-point { width: 10px; height: 10px; flex-basis: 10px; border: 2px solid #5794f2; border-radius: 50%; background: transparent; }
	.fgt-trace-legend-icon-no-response, .fgt-trace-legend-icon-denied { background-color: #e02f44; }
	.fgt-trace-legend-icon-error { background-color: #ff9830; }
	.fgt-trace-legend-icon-accepted { background-color: #56a64b; }
	.fgt-trace-legend-icon-other { background-color: #5794f2; }
	.fgt-trace-empty { margin: 16px 0; }
	@media (max-width: 1100px) { .fgt-trace-chart { max-height: 70vh; } }
	@media (max-width: 700px) {
		.fgt-trace-panel .trace-tree { flex-basis: 38%; }
		.fgt-trace-panel .trace-tree-row { padding-right: 6px; padding-left: 6px; }
		.fgt-trace-panel .trace-time-tick:nth-child(2), .fgt-trace-panel .trace-time-tick:nth-child(4) { display: none; }
		.fgt-trace-panel .trace-waterfall { padding-right: 6px; padding-left: 6px; }
	}
	@media (max-width: 420px) {
		.fgt-trace-panel .trace-tree { flex-basis: 42%; }
		.fgt-trace-panel .trace-time-tick:nth-child(3) { display: none; }
		.fgt-trace-panel .trace-time-tick > span { font-size: 10px; }
	}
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
	\Modules\FortigateLogs\Translator::text('General') => ['date', 'time', 'devname', 'devid', 'vd', 'type', 'subtype', 'logid', 'eventtime', 'tz'],
	\Modules\FortigateLogs\Translator::text('Security') => ['level'],
	\Modules\FortigateLogs\Translator::text('Source') => ['user', 'srcip', 'srcport', 'srcintf', 'srcintfrole', 'srccountry'],
	\Modules\FortigateLogs\Translator::text('Destination') => ['dstip', 'dstport', 'dstintf', 'dstintfrole', 'dstcountry'],
	\Modules\FortigateLogs\Translator::text('Action and policy') => ['action', 'policyid', 'policyname', 'policytype', 'service', 'proto', 'trandisp', 'transip', 'transport'],
	\Modules\FortigateLogs\Translator::text('Session and traffic') => ['sessionid', 'duration', 'sentbyte', 'rcvdbyte', 'sentpkt', 'rcvdpkt']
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
		$groups[\Modules\FortigateLogs\Translator::text('Other attributes')] = $remaining;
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
			new CTag('strong', true, \Modules\FortigateLogs\Translator::text('Log details')),
			(new CButtonIcon(ZBX_ICON_CLOSE))->setId('fgt-trace-close')->setAttribute('aria-label', \Modules\FortigateLogs\Translator::text('Close'))
		]))->addClass('fgt-log-panel-header')->addClass('overlay-dialogue-header'))
		->addItem((new CDiv())->setId('fgt-trace-groups')->addClass('fgt-log-groups')));
$page->addItem($details_panel);

$chart = (new CDiv())->addClass('trace-view-container');
$scroll = (new CDiv())->addClass('trace-scroll');
$body = (new CDiv())->addClass('trace-body');
$tree = (new CDiv())->addClass('trace-tree');
$tree->addItem((new CDiv(\Modules\FortigateLogs\Translator::text('Event / endpoints')))->addClass('trace-tree-header'));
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
	$event_title = trim(($fields['subtype'] ?? $fields['type'] ?? \Modules\FortigateLogs\Translator::text('Traffic')).' · '.$action, ' ·');
	$forward_text = \Modules\FortigateLogs\Translator::text('Forward').': '.($endpoints !== '' ? $endpoints : '—');
	$return_lines = [];
	if ($received_bytes > 0) {
		$return_text = \Modules\FortigateLogs\Translator::text('Return').': '.($destination !== '' ? $destination.' → '.$source : '—');
		$return_lines[] = (new CDiv($return_text))->setAttribute('title', $return_text);
	}
	elseif ($response_missing) {
		$return_text = \Modules\FortigateLogs\Translator::text('Return').': no response';
		$return_lines[] = (new CDiv($return_text))->setAttribute('title', $return_text);
	}
	$tooltip = zbx_date2str('Y-m-d H:i:s', $interval['start']).' – '.zbx_date2str('Y-m-d H:i:s', $interval['end'])
		.($interval['duration'] > 0 ? ' ('.$interval['duration'].' s)' : '');
	$meta = (new CDiv())
		->addItem((new CDiv($event_title))->addClass('fgt-trace-title')->setAttribute('title', $event_title))
		->addItem((new CDiv([
			(new CDiv($forward_text))->setAttribute('title', $forward_text),
			...$return_lines
		]))->addClass('fgt-trace-subtitle'));
	$tree_rows->addItem((new CDiv($meta))
		->addClass('trace-tree-row fgt-trace-row')
		->setAttribute('data-trace-index', (string) $index)
		->setAttribute('role', 'button')
		->setAttribute('tabindex', '0')
		->setAttribute('aria-label', \Modules\FortigateLogs\Translator::text('Open log details')));

	$waterfall_row = (new CDiv())
		->addClass('trace-waterfall-row fgt-trace-row')
		->setAttribute('data-trace-index', (string) $index)
		->setAttribute('role', 'button')
		->setAttribute('tabindex', '0')
		->setAttribute('aria-label', \Modules\FortigateLogs\Translator::text('Open log details'));
	if ($interval['duration'] > 0) {
		$bar_style = '--trace-span-start: '.$start_percent.'%; --trace-span-width: '.$width_percent.'%;';
		$waterfall_row->addItem((new CDiv())
			->addClass('trace-span-bar is-forward'.($bar_class !== '' ? ' '.$bar_class : ''))
			->setAttribute('style', $bar_style)
			->setAttribute('title', \Modules\FortigateLogs\Translator::text('Forward').': '.$source.' → '.$destination.' · '.number_format($sent_bytes, 0, '.', ',').' bytes; '.$tooltip)
			->setAttribute('aria-label', \Modules\FortigateLogs\Translator::text('Forward traffic')));
		if ($received_bytes > 0 || $response_missing) {
			$waterfall_row->addItem((new CDiv())
				->addClass('trace-span-bar is-reverse'.($response_missing ? ' is-failure' : '')
					.($bar_class !== '' ? ' '.$bar_class : ''))
				->setAttribute('style', $bar_style)
				->setAttribute('title', \Modules\FortigateLogs\Translator::text('Return').': '.$destination.' → '.$source
					.($response_missing ? ' · no response detected' : ' · '.number_format($received_bytes, 0, '.', ',').' bytes')
					.'; '.$tooltip)
				->setAttribute('aria-label', $response_missing ? \Modules\FortigateLogs\Translator::text('Expected response missing') : \Modules\FortigateLogs\Translator::text('Return traffic')));
		}
		$overview->addItem((new CDiv())
			->addClass('trace-overview-bar'.($bar_class !== '' ? ' '.$bar_class : ''))
			->setAttribute('style', '--trace-span-start: '.$start_percent.'%; --trace-span-width: '.$width_percent.'%;')
			->setAttribute('title', $tooltip)
			->setAttribute('data-trace-index', (string) $index)
			->setAttribute('role', 'button')
			->setAttribute('tabindex', '0')
			->setAttribute('aria-label', \Modules\FortigateLogs\Translator::text('Show log in waterfall')));
	}
	else {
		$overview->addItem((new CDiv())
			->addClass('trace-overview-marker'.($bar_class !== '' ? ' '.$bar_class : ''))
			->setAttribute('style', '--trace-event-position: '.$start_percent.'%;')
			->setAttribute('title', $tooltip)
			->setAttribute('data-trace-index', (string) $index)
			->setAttribute('role', 'button')
			->setAttribute('tabindex', '0')
			->setAttribute('aria-label', \Modules\FortigateLogs\Translator::text('Show log in waterfall')));
		$waterfall_row->addItem((new CDiv())
			->addClass('trace-event-marker is-forward'.($bar_class !== '' ? ' '.$bar_class : ''))
			->setAttribute('style', '--trace-event-position: '.$start_percent.'%;')
			->setAttribute('title', $tooltip)
			->setAttribute('aria-label', $tooltip));
		if ($response_missing) {
			$waterfall_row->addItem((new CDiv())
				->addClass('trace-event-marker is-reverse is-failure')
				->setAttribute('style', '--trace-event-position: '.$start_percent.'%;')
				->setAttribute('title', \Modules\FortigateLogs\Translator::text('No response detected for a request/response service'))
				->setAttribute('aria-label', \Modules\FortigateLogs\Translator::text('Expected response missing')));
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
	$page->addItem((new CWarning(\Modules\FortigateLogs\Translator::text('No traffic logs found for this FortiGate session.')))->addClass('fgt-trace-empty'));
}
else {
	$legend_items = [];
	foreach ([
		'forward' => \Modules\FortigateLogs\Translator::text('Forward traffic'),
		'return' => \Modules\FortigateLogs\Translator::text('Return traffic'),
		'point' => \Modules\FortigateLogs\Translator::text('Point event'),
		'no-response' => \Modules\FortigateLogs\Translator::text('No response'),
		'denied' => \Modules\FortigateLogs\Translator::text('Denied / blocked'),
		'error' => \Modules\FortigateLogs\Translator::text('Error / failed'),
		'accepted' => \Modules\FortigateLogs\Translator::text('Accepted / closed'),
		'other' => \Modules\FortigateLogs\Translator::text('Other action')
	] as $symbol => $label) {
		$legend_items[] = (new CDiv([
			(new CTag('span', true))->addClass('fgt-trace-legend-icon fgt-trace-legend-icon-'.$symbol),
			new CTag('span', true, $label)
		]))->addClass('fgt-trace-legend-item');
	}
	$page->addItem((new CDiv($legend_items))->addClass('fgt-trace-legend'));
	$trace_id = \Modules\FortigateLogs\Translator::text('Trace ID: ').$data['serial'].' / '.($data['vdom'] !== '' ? $data['vdom'].' / ' : '').$data['sessionid'];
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
	\Modules\FortigateLogs\Translator::text('Each bar represents the duration reported by a FortiGate traffic log; point events appear as markers. This is a session timeline built from logs, not packet capture or distributed tracing spans.')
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
	const scrollToWaterfallRecord = function(index) {
		const chart = workspace.querySelector(".trace-view-container");
		const row = workspace.querySelector(".trace-waterfall-row[data-trace-index=\"" + index + "\"]");
		if (!chart || !row) return;

		workspace.querySelectorAll(".fgt-trace-row.is-selected").forEach(function(selected) {
			selected.classList.remove("is-selected");
		});
		workspace.querySelectorAll(".fgt-trace-row[data-trace-index=\"" + index + "\"]").forEach(function(matchingRow) {
			matchingRow.classList.add("is-selected");
		});

		const chartRect = chart.getBoundingClientRect();
		const rowRect = row.getBoundingClientRect();
		const top = chart.scrollTop + rowRect.top - chartRect.top - (chart.clientHeight - row.clientHeight) / 2;
		chart.scrollTo({top: Math.max(0, top), behavior: "smooth"});
	};
	workspace.addEventListener("click", function(event) {
		const overviewItem = event.target.closest(".trace-overview-bar[data-trace-index], .trace-overview-marker[data-trace-index]");
		if (overviewItem) {
			scrollToWaterfallRecord(overviewItem.dataset.traceIndex);
			return;
		}
		const row = event.target.closest(".fgt-trace-row");
		if (row) {
			selectRecord(row);
		}
	});
	workspace.addEventListener("keydown", function(event) {
		const overviewItem = event.target.closest(".trace-overview-bar[data-trace-index], .trace-overview-marker[data-trace-index]");
		if (overviewItem && (event.key === "Enter" || event.key === " ")) {
			event.preventDefault();
			scrollToWaterfallRecord(overviewItem.dataset.traceIndex);
			return;
		}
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
