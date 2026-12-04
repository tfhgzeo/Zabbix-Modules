<?php

/** @var CView $this */
/** @var array $data */

$this->addJsFile('class.calendar.js');
$this->addJsFile('gtlc.js');

$page = (new CHtmlPage())->setTitle(\Modules\FortigateLogs\Translator::text('FortiGate traffic relationship map'));
$back_url = (new CUrl('zabbix.php'))
	->setArgument('action', 'fortigate.traffic')
	->setArgument('from', $data['timeline']['from'])
	->setArgument('to', $data['timeline']['to'])
	->setArgument('profileIdx', $data['timeline']['profileIdx'])
	->setArgument('profileIdx2', $data['timeline']['profileIdx2'])
	->setArgument('hostids', $data['hostids'])
	->setArgument('groupids', $data['groupids'])
	->setArgument('service', $data['service'])
	->setArgument('destination', $data['destination'])
	->setArgument('source', $data['source'])
	->setArgument('log_action', $data['action'])
	->setArgument('severity', $data['severity'])
	->setArgument('search', $data['search']);
$page->addItem((new CLink(\Modules\FortigateLogs\Translator::text('Back to Traffic Logs'), $back_url))->addClass('button'));

$relation_filters = (new CFormGrid())
	->addClass(CFormGrid::ZBX_STYLE_FORM_GRID_LABEL_WIDTH_TRUE)
	->addItem([
		new CLabel(\Modules\FortigateLogs\Translator::text('Host'), 'hostids__ms'),
		new CFormField((new CMultiSelect([
			'name' => 'hostids[]',
			'object_name' => 'hosts',
			'data' => $data['hosts_ms'],
			'popup' => [
				'parameters' => [
					'srctbl' => 'hosts',
					'srcfld1' => 'hostid',
					'dstfrm' => 'zbx_filter',
					'dstfld1' => 'hostids_',
					'real_hosts' => 1
				]
			]
		]))->setWidth(ZBX_TEXTAREA_FILTER_SMALL_WIDTH))
	])
	->addItem([
		new CLabel(\Modules\FortigateLogs\Translator::text('Service'), 'service'),
		new CFormField((new CTextBox('service', $data['service'], false, 64))
			->setAttribute('placeholder', \Modules\FortigateLogs\Translator::text('Type a service')))
	])
	->addItem([
		new CLabel(\Modules\FortigateLogs\Translator::text('Source'), 'source'),
		new CFormField((new CTextBox('source', $data['source'], false, 64))
			->setAttribute('placeholder', \Modules\FortigateLogs\Translator::text('Type a source IP or port')))
	])
	->addItem([
		new CLabel(\Modules\FortigateLogs\Translator::text('Destination'), 'destination'),
		new CFormField((new CTextBox('destination', $data['destination'], false, 64))
			->setAttribute('placeholder', \Modules\FortigateLogs\Translator::text('Type a destination IP, port or hostname')))
	]);
$filter = (new CFilter())
	->setResetUrl((new CUrl('zabbix.php'))->setArgument('action', 'fortigate.relations'))
	->setProfile($data['timeline']['profileIdx'], $data['timeline']['profileIdx2'])
	->setActiveTab($data['active_tab'])
	->addTimeSelector($data['timeline']['from'], $data['timeline']['to'], ZBX_DATE_TIME)
	->addFilterTab(\Modules\FortigateLogs\Translator::text('Filter'), [$relation_filters])
	->addVar('action', 'fortigate.relations')
	->addVar('groupids', $data['groupids'])
	->addVar('log_action', $data['action'])
	->addVar('severity', $data['severity'])
	->addVar('search', $data['search']);
$page->addItem($filter);

$pairs = [];
foreach ($data['logs'] as $log) {
	$fields = $log['fields'] ?? [];
	$source_ip = trim((string) ($fields['srcip'] ?? ''));
	$destination_ip = trim((string) ($fields['dstip'] ?? ''));
	if ($source_ip === '' || $destination_ip === '') {
		continue;
	}

	$service_name = trim((string) ($fields['service'] ?? $fields['app'] ?? $fields['appcat'] ?? $fields['catdesc'] ?? ''));
	if ($service_name === '') {
		$service_name = \Modules\FortigateLogs\Translator::text('Unknown service');
	}
	$key = $source_ip."\0".$service_name;
	if (!isset($pairs[$key])) {
		$pairs[$key] = [
			'source' => $source_ip,
			'service' => $service_name,
			'count' => 0,
			'blocked' => 0
		];
	}
	$pairs[$key]['count']++;
	$action = strtolower(trim((string) ($fields['action'] ?? '')));
	$level = strtolower(trim((string) ($fields['level'] ?? '')));
	if (str_contains($action, 'deny') || str_contains($action, 'block') || ($action === 'close' && $level === 'error')) {
		$pairs[$key]['blocked']++;
	}
}

$source_totals = [];
$service_totals = [];
foreach ($pairs as $pair) {
	$source_totals[$pair['source']] = ($source_totals[$pair['source']] ?? 0) + $pair['count'];
	$service_totals[$pair['service']] = ($service_totals[$pair['service']] ?? 0) + $pair['count'];
}
arsort($source_totals);
arsort($service_totals);
$source_nodes = array_slice(array_keys($source_totals), 0, 10);
$service_nodes = array_slice(array_keys($service_totals), 0, 10);
$pairs = array_values(array_filter($pairs, static fn(array $pair): bool =>
	in_array($pair['source'], $source_nodes, true) && in_array($pair['service'], $service_nodes, true)
));
usort($pairs, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);
$pairs = array_slice($pairs, 0, 20);
$pair_indexes = [];
$pair_logs = [];
foreach ($pairs as $index => &$pair) {
	$pair['id'] = 'flow-'.$index;
	$key = $pair['source']."\0".$pair['service'];
	$pair_indexes[$key] = $index;
	$pair_logs[$index] = [];
}
unset($pair);

foreach ($data['logs'] as $log) {
	$fields = $log['fields'] ?? [];
	$source_ip = trim((string) ($fields['srcip'] ?? ''));
	$destination_ip = trim((string) ($fields['dstip'] ?? ''));
	$service_name = trim((string) ($fields['service'] ?? $fields['app'] ?? $fields['appcat'] ?? $fields['catdesc'] ?? ''));
	if ($service_name === '') {
		$service_name = \Modules\FortigateLogs\Translator::text('Unknown service');
	}
	$key = $source_ip."\0".$service_name;
	if (!isset($pair_indexes[$key])) {
		continue;
	}

	$timestamp = (string) ($fields['eventtime'] ?? $log['timestamp'] ?? '');
	if (ctype_digit($timestamp)) {
		$timestamp = (int) (strlen($timestamp) > 10 ? substr($timestamp, 0, 10) : $timestamp);
	}
	else {
		$parsed_timestamp = strtotime($timestamp);
		$timestamp = $parsed_timestamp === false ? 0 : $parsed_timestamp;
	}
	$source = $source_ip.(isset($fields['srcport']) ? ':'.$fields['srcport'] : '');
	$destination = $destination_ip.(isset($fields['dstport']) ? ':'.$fields['dstport'] : '');
	$pair_logs[$pair_indexes[$key]][] = [
		'time' => $timestamp > 0 ? zbx_date2str('Y-m-d H:i:s', $timestamp) : '',
		'action' => (string) ($fields['action'] ?? ''),
		'source' => $source,
		'destination' => $destination,
		'service' => $service_name,
		'message' => (string) ($fields['msg'] ?? $fields['logdesc'] ?? $fields['url'] ?? $fields['error'] ?? ''),
		'fields' => $fields,
		'body' => (string) ($log['body'] ?? '')
	];
}

$pairs = array_map(static function(array $pair, int $index) use ($pair_logs): array {
	$pair['logs'] = $pair_logs[$index];
	return $pair;
}, $pairs, array_keys($pairs));
$source_totals = [];
$service_totals = [];
foreach ($pairs as $pair) {
	$source_totals[$pair['source']] = ($source_totals[$pair['source']] ?? 0) + $pair['count'];
	$service_totals[$pair['service']] = ($service_totals[$pair['service']] ?? 0) + $pair['count'];
}
arsort($source_totals);
arsort($service_totals);
$source_nodes = array_keys($source_totals);
$service_nodes = array_keys($service_totals);
$graph_data = [
	'nodes' => [],
	'links' => [],
	'labels' => [
		'source' => \Modules\FortigateLogs\Translator::text('Source'),
		'destination' => \Modules\FortigateLogs\Translator::text('Service'),
		'service_legend' => \Modules\FortigateLogs\Translator::text('Service colors'),
		'logs' => \Modules\FortigateLogs\Translator::text('logs'),
		'blocked' => \Modules\FortigateLogs\Translator::text('blocked'),
		'blocked_legend' => \Modules\FortigateLogs\Translator::text('Dashed links include blocked traffic'),
		'log_table_title' => \Modules\FortigateLogs\Translator::text('Logs for this flow'),
		'log_count' => \Modules\FortigateLogs\Translator::text('Logs: %1$s'),
		'time' => \Modules\FortigateLogs\Translator::text('Time'),
		'action' => \Modules\FortigateLogs\Translator::text('Action'),
		'source_column' => \Modules\FortigateLogs\Translator::text('Source'),
		'destination_column' => \Modules\FortigateLogs\Translator::text('Destination'),
		'service_column' => \Modules\FortigateLogs\Translator::text('Service'),
		'message' => \Modules\FortigateLogs\Translator::text('Message'),
		'open_logs' => \Modules\FortigateLogs\Translator::text('Open related logs'),
		'load_error' => \Modules\FortigateLogs\Translator::text('Could not load the D3 Sankey visualization.'),
		'layout_error' => \Modules\FortigateLogs\Translator::text('Could not arrange the traffic relationships.'),
		'aria_label' => \Modules\FortigateLogs\Translator::text('FortiGate traffic source and service relationship map'),
		'absolute_datetime' => \Modules\FortigateLogs\Translator::text('Absolute Date/Time'),
		'other_attributes' => \Modules\FortigateLogs\Translator::text('Other attributes'),
		'complete_log' => \Modules\FortigateLogs\Translator::text('Complete log'),
		'raw_log' => \Modules\FortigateLogs\Translator::text('Raw log'),
		'detail_groups' => [
			'general' => \Modules\FortigateLogs\Translator::text('General'),
			'source' => \Modules\FortigateLogs\Translator::text('Source'),
			'destination' => \Modules\FortigateLogs\Translator::text('Destination'),
			'action_policy' => \Modules\FortigateLogs\Translator::text('Action and policy'),
			'security' => \Modules\FortigateLogs\Translator::text('Security'),
			'session_traffic' => \Modules\FortigateLogs\Translator::text('Session and traffic')
		],
		'detail_field_labels' => array_combine(
			['date', 'time', 'eventtime', 'tz', 'devname', 'devid', 'vd', 'type', 'subtype', 'logid', 'user',
				'srcip', 'srcport', 'srcintf', 'srccountry', 'dstip', 'dstport', 'hostname', 'url', 'dstintf',
				'dstcountry', 'action', 'service', 'policyname', 'policyid', 'proto', 'httpmethod', 'reqtype',
				'direction', 'level', 'profile', 'error', 'sessionid', 'duration', 'sentbyte', 'rcvdbyte',
				'sentpkt', 'rcvdpkt', 'msg', 'logdesc'],
			array_map(
				static fn(string $label): string => \Modules\FortigateLogs\Translator::text($label),
				['Date', 'Time', 'Event timestamp', 'Timezone', 'Device', 'Serial Number', 'VDOM', 'Type', 'Subtype',
					'Log ID', 'User', 'Source IP', 'Source Port', 'Source Interface', 'Source Country', 'Destination IP',
					'Destination Port', 'Hostname', 'URL', 'Destination Interface', 'Destination Country', 'Action', 'Service',
					'Policy', 'Policy ID', 'Protocol', 'HTTP method', 'Request type', 'Direction', 'Severity', 'Profile',
					'Error', 'Session ID', 'Duration', 'Bytes sent', 'Bytes received', 'Packets sent', 'Packets received',
					'Message', 'Log description']
			)
		)
	]
];
foreach ($source_nodes as $ip) {
	$graph_data['nodes'][] = ['id' => 'source:'.$ip, 'name' => $ip, 'kind' => 'source'];
}
foreach ($service_nodes as $service_name) {
	$graph_data['nodes'][] = ['id' => 'service:'.$service_name, 'name' => $service_name, 'kind' => 'service'];
}
foreach ($pairs as $pair) {
	$graph_data['links'][] = [
		'id' => $pair['id'],
		'source' => 'source:'.$pair['source'],
		'target' => 'service:'.$pair['service'],
		'service' => $pair['service'],
		'value' => $pair['count'],
		'blocked' => $pair['blocked'],
		'logs' => $pair['logs']
	];
}

$page->addItem(new CTag('style', true, '
	.fgt-relation-map { margin-top: 16px; padding: 16px; overflow-x: auto; border: 1px solid rgba(128,128,128,.28); border-radius: var(--surface-border-radius, 4px); background: var(--table-bg-color, var(--body-bg-color, inherit)); }
	.fgt-relation-map h2 { margin: 0 0 6px; }
	.fgt-relation-map-description { margin: 0 0 14px; color: var(--font-alt-color, #999); }
	.fgt-relation-chart { width: 100%; min-width: 760px; }
	.fgt-relation-chart svg { display: block; width: 100%; height: auto; overflow: visible; }
	.fgt-relation-edge { transition: opacity .15s ease; }
	.fgt-relation-edge { cursor: pointer; }
	.fgt-relation-node rect { stroke: rgba(255,255,255,.6); stroke-width: 1px; rx: 3px; }
	.fgt-relation-node-source rect { fill: #5794f2; }
	.fgt-relation-node-service rect { stroke: rgba(255,255,255,.6); }
	.fgt-relation-node text { fill: var(--font-color, currentColor); font-size: 12px; }
	.fgt-relation-column-label { fill: var(--font-alt-color, #999); font-size: 12px; font-weight: 600; }
	.fgt-relation-legend { display: flex; flex-wrap: wrap; gap: 8px 16px; margin: 14px 0 4px; color: var(--font-alt-color, #999); font-size: 12px; }
	.fgt-relation-legend-item { display: inline-flex; align-items: center; gap: 6px; }
	.fgt-relation-legend-swatch { width: 18px; height: 8px; border-radius: 999px; background: #5794f2; }
	.fgt-relation-legend-swatch.is-blocked { height: 0; border-top: 2px dashed var(--font-alt-color, #999); border-radius: 0; background: none; }
	.fgt-relation-color-legends { display: flex; flex-wrap: wrap; gap: 12px 28px; margin: 14px 0 4px; color: var(--font-alt-color, #999); font-size: 12px; }
	.fgt-relation-color-legend-group { min-width: 220px; }
	.fgt-relation-color-legend-title { display: block; margin-bottom: 7px; color: var(--font-color, currentColor); font-weight: 600; }
	.fgt-relation-color-legend-items { display: flex; flex-wrap: wrap; gap: 7px 14px; }
	.fgt-relation-color-legend-item { display: inline-flex; align-items: center; gap: 6px; }
	.fgt-relation-color-legend-swatch { width: 10px; height: 10px; border-radius: 2px; }
	.fgt-relation-log-panel { margin-top: 16px; padding: 12px; border: 1px solid rgba(128,128,128,.28); border-radius: var(--surface-border-radius, 4px); background: var(--body-bg-color, inherit); }
	.fgt-relation-log-panel h3 { margin: 0; }
	.fgt-relation-log-panel-header { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin-bottom: 10px; }
	.fgt-relation-log-count { color: var(--font-alt-color, #999); }
	.fgt-relation-log-table-wrap { max-height: 520px; overflow: auto; }
	.fgt-relation-log-table { width: 100%; }
	.fgt-relation-log-row { cursor: pointer; }
	.fgt-relation-log-row:hover { background: rgba(128,128,128,.12); }
	.fgt-relation-detail-overlay[hidden] { display: none; }
	.fgt-relation-detail-overlay:not([hidden]) { position: fixed; inset: 0; z-index: 1200; display: flex; justify-content: flex-end; background: rgba(0,0,0,.38); }
	.fgt-relation-detail-panel { box-sizing: border-box; width: min(580px, 92vw); height: 100%; overflow-y: auto; padding: 16px; background: var(--body-bg-color, #292929); color: var(--font-color, inherit); }
	.fgt-relation-detail-header { display: flex; align-items: center; justify-content: space-between; padding: 12px 0; }
	.fgt-relation-detail-header .btn-icon { box-sizing: border-box; width: 32px; min-width: 32px; height: 32px; padding: 0; }
	.fgt-relation-detail-header .btn-icon::before { display: inline-block; width: 12px; height: 12px; font-size: 12px !important; line-height: 12px; }
	.fgt-relation-detail-section { border-bottom: 1px solid rgba(128,128,128,.25); }
	.fgt-relation-detail-toggle { display: flex; align-items: center; gap: 8px; width: 100%; min-height: 34px; padding: 6px 8px; border: 0; background: rgba(128,128,128,.16); color: inherit; text-align: left; cursor: pointer; }
	.fgt-relation-detail-toggle .fgt-log-group-icon { display: inline-flex; width: 13px; height: 13px; align-items: center; justify-content: center; border-radius: 2px; background: rgba(128,128,128,.5); color: var(--body-bg-color, #292929); font-size: 12px; font-weight: 700; line-height: 1; }
	.fgt-relation-detail-content { padding: 8px 6px; }
	.fgt-relation-detail-pair { display: grid; grid-template-columns: minmax(145px, 44%) minmax(0, 1fr); gap: 12px; padding: 5px 8px; }
	.fgt-relation-detail-key { color: var(--font-alt-color, #999); }
	.fgt-relation-detail-value { overflow-wrap: anywhere; white-space: pre-wrap; }
'));

$map_content = [
	new CTag('h2', true, \Modules\FortigateLogs\Translator::text('Traffic relationship map')),
	new CTag('p', true, \Modules\FortigateLogs\Translator::text('Connections show which services each source uses. Click a connection to view the matching logs and their destinations. Dashed connections include blocked traffic.'))
		->addClass('fgt-relation-map-description')
];
if (!$pairs) {
	$map_content[] = new CWarning(\Modules\FortigateLogs\Translator::text('No traffic logs with source and destination IP addresses were found for these filters.'));
}
else {
	$map_content[] = (new CDiv())->setId('fgt-relation-chart')->addClass('fgt-relation-chart');
	$map_content[] = (new CDiv([
		(new CDiv([
			(new CDiv())->addClass('fgt-relation-legend-swatch is-blocked'), new CTag('span', true, \Modules\FortigateLogs\Translator::text('Dashed links include blocked traffic'))
		]))->addClass('fgt-relation-legend-item')
	]))->addClass('fgt-relation-legend');
}
$page->addItem((new CDiv($map_content))->addClass('fgt-relation-map'));

$detail_overlay = (new CDiv())
	->setId('fgt-relation-detail-overlay')
	->addClass('fgt-relation-detail-overlay')
	->setAttribute('hidden', 'hidden')
	->addItem((new CDiv())
		->addClass('fgt-relation-detail-panel')
		->addClass('overlay-dialogue')
		->addItem((new CDiv([
			new CTag('strong', true, \Modules\FortigateLogs\Translator::text('Log details')),
			(new CButtonIcon(ZBX_ICON_CLOSE))
				->setId('fgt-relation-detail-close')
				->setAttribute('aria-label', \Modules\FortigateLogs\Translator::text('Close'))
				->setAttribute('title', \Modules\FortigateLogs\Translator::text('Close'))
		]))->addClass('fgt-relation-detail-header')->addClass('overlay-dialogue-header'))
		->addItem((new CDiv())->setId('fgt-relation-detail-groups')));
$page->addItem($detail_overlay);

if ($graph_data['links']) {
	zbx_add_post_js('FortiGateRelationMap.init("fgt-relation-chart", '.zbx_jsvalue($graph_data).');');
}

if (!empty($data['error'])) {
	$page->addItem(new CWarning($data['error']));
}
if (!empty($data['host_lookup_error'])) {
	$page->addItem(new CWarning(\Modules\FortigateLogs\Translator::text('Could not look up FortiGate hosts. Check host read permissions for this Zabbix user.')));
}

$time_control_data = [
	'timeline' => $data['timeline'],
	'active_tab' => $data['active_tab']
];
$time_control_object = [
	'id' => 'timeline_1',
	'domid' => 'fortigate_relations',
	'loadSBox' => 0,
	'loadImage' => 0,
	'dynamic' => 0,
	'mainObject' => 1
];
zbx_add_post_js(
	'timeControl.addObject("fortigate_relations", '.zbx_jsvalue($time_control_data).', '.zbx_jsvalue($time_control_object).');'
);
zbx_add_post_js('timeControl.processObjects();');

$page->show();
