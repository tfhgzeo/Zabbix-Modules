<?php

namespace Modules\FortigateLogs\Actions;

use API,
	CController,
	CControllerResponseData,
	CProfile,
	CRangeTimeParser;

class FortiGateLogs extends CController {
	private const FETCH_LIMIT = 5000;
	private const SEVERITY_CATEGORIES = [
		'emergency', 'alert', 'critical', 'error', 'warning', 'notification', 'information', 'debug'
	];

	protected function getSelectedLogType(): string {
		return 'traffic';
	}

	protected function matchesSelectedLog(array $fields): bool {
		return ($fields['type'] ?? '') === $this->getSelectedLogType();
	}

	protected function getRouteActionName(): string {
		return match ($this->getSelectedLogType()) {
			'system' => 'fortigate.system',
			'webfilter' => 'fortigate.webfilter',
			default => 'fortigate.traffic'
		};
	}

	public function init(): void {
		$this->disableCsrfValidation();
	}

	protected function checkInput(): bool {
		$fields = [
			'from' => 'string',
			'to' => 'string',
			'hostids' => 'array',
			'groupids' => 'array',
			'service' => 'string',
			'destination' => 'string',
			'source' => 'string',
			'event' => 'string',
			'log_action' => 'string',
			'severity' => 'array',
			'search' => 'string',
			'page' => 'ge 1'
		];

		$ret = $this->validateInput($fields);
		if ($ret && $this->hasInput('severity')) {
			$ret = is_array($this->getInput('severity'))
				&& !array_diff($this->getInput('severity'), self::SEVERITY_CATEGORIES);
		}
		foreach (['hostids', 'groupids'] as $field) {
			if ($ret && $this->hasInput($field)) {
				$ids = $this->getInput($field);
				$ret = is_array($ids) && count($ids) === count(array_filter($ids,
					static fn($id): bool => ctype_digit((string) $id) && (int) $id > 0
				));
			}
		}
		if ($ret) {
			$ret = $this->validateTimeSelectorPeriod();
		}
		if (!$ret) {
			$this->setResponse(new CControllerResponseData([
				'error' => \Modules\FortigateLogs\Translator::text('Invalid filter values.'),
				'logs' => [],
				'log_type' => $this->getSelectedLogType(),
				'action_name' => $this->getRouteActionName(),
				'timeline' => [
					'from' => 'now-1d',
					'to' => 'now',
				'profileIdx' => 'web.toptriggers.filter',
					'profileIdx2' => 0
				],
				'active_tab' => 1,
				'hostids' => [],
				'groupids' => [],
				'hosts_ms' => [],
				'groups_ms' => [],
				'available_services' => [],
				'available_sources' => [],
				'available_destinations' => [],
				'service' => '',
				'destination' => '',
				'source' => '',
				'event' => '',
				'action' => '',
				'severity' => [],
				'search' => '',
				'page' => 1,
				'total' => 0,
				'host_lookup_error' => false
			]));
		}

		return $ret;
	}

	protected function checkPermissions(): bool {
		return true;
	}

	protected function doAction(): void {
		$log_type = $this->getSelectedLogType();
		$is_traffic = $log_type !== 'system';
		$action_name = $this->getRouteActionName();
		$hostids = $this->normalizeIds($this->getInput('hostids', []));
		$groupids = $this->normalizeIds($this->getInput('groupids', []));
		$service = trim($this->getInput('service', ''));
		$destination = trim($this->getInput('destination', ''));
		$source = trim($this->getInput('source', ''));
		$event = trim($this->getInput('event', ''));
		$action = trim($this->getInput('log_action', ''));
		$severity = $this->getInput('severity', []);
		$search = trim($this->getInput('search', ''));
		$page = max(1, (int) $this->getInput('page', 1));
		$timeselector_options = [
			// Zabbix 8.0 only accepts core profile indexes in its time-selector
			// update controller. Reuse the top-triggers slot for this module.
			'profileIdx' => 'web.toptriggers.filter',
			'profileIdx2' => 0,
			'from' => $this->hasInput('from') ? $this->getInput('from') : null,
			'to' => $this->hasInput('to') ? $this->getInput('to') : null
		];
		updateTimeSelectorPeriod($timeselector_options);
		$timeline = getTimeSelectorPeriod($timeselector_options);
		$time_from = $this->parseTimeSelectorValue($timeline['from'], true);
		$time_till = $this->parseTimeSelectorValue($timeline['to'], false);
		$params = [
			'output' => 'extend',
			'time_from' => $time_from,
			'time_till' => $time_till,
			'sortfield' => 'timestamp',
			'sortorder' => 'DESC',
			'limit' => self::FETCH_LIMIT
		];

		if ($search !== '') {
			$params['search'] = ['body' => $search];
		}

		$error = null;
		$previous_error_handler = null;
		$previous_error_handler = set_error_handler(
			static function (int $severity, string $message, string $file, int $line) use (&$previous_error_handler): bool {
				if ($severity === E_DEPRECATED
						&& str_contains($message, 'curl_close() is deprecated')
						&& basename($file) === 'ApmDbClickHouse.php') {
					return true;
				}

				if (is_callable($previous_error_handler)) {
					return (bool) call_user_func($previous_error_handler, $severity, $message, $file, $line);
				}

				return false;
			},
			E_DEPRECATED
		);
		try {
			$logs = API::ApmLog()->get($params);
		}
		catch (\Throwable $e) {
			$logs = [];
			$error = \Modules\FortigateLogs\Translator::text('Could not retrieve APM logs. Check the user role permissions and telemetry data source.');
		}
		finally {
			restore_error_handler();
		}

		$rows = [];
		$available_services = [];
		$available_sources = [];
		$available_destinations = [];
		$serials = [];
		foreach ($logs as $log) {
			$fields = $this->parseKeyValueLog((string) ($log['body'] ?? ''));
			$device_serial = $fields['devid'] ?? $fields['serial'] ?? $fields['serial_number'] ?? '';
			if ($device_serial !== '') {
				$serials[strtoupper($device_serial)] = true;
			}
		}
		$fortigate_hosts = $this->getFortiGateHosts(array_keys($serials), $hostids, $groupids);
		$host_lookup_error = ($fortigate_hosts === null);
		$fortigate_hosts = $fortigate_hosts ?? [];
		$hosts_ms = [];
		$groups_ms = [];
		try {
			if ($hostids) {
				foreach (API::Host()->get(['output' => ['hostid', 'name'], 'hostids' => $hostids]) as $selected_host) {
					$hosts_ms[] = ['id' => $selected_host['hostid'], 'name' => $selected_host['name']];
				}
			}
			if ($groupids) {
				foreach (API::HostGroup()->get(['output' => ['groupid', 'name'], 'groupids' => $groupids]) as $selected_group) {
					$groups_ms[] = ['id' => $selected_group['groupid'], 'name' => $selected_group['name']];
				}
			}
		}
		catch (\Throwable $e) {
			$host_lookup_error = true;
		}

		foreach ($logs as $log) {
			$body = (string) ($log['body'] ?? '');
			$fields = $this->parseKeyValueLog($body);
			if (!$this->matchesSelectedLog($fields)) {
				continue;
			}
			// FortiGate syslog records include the device identifier (devid).
			if (!isset($fields['devid']) && !isset($fields['serial']) && !isset($fields['serial_number'])) {
				continue;
			}
			$device_serial = strtoupper($fields['devid'] ?? $fields['serial'] ?? $fields['serial_number'] ?? '');
			$matched_hosts = $fortigate_hosts[$device_serial] ?? [];
			if ($hostids && !array_intersect($hostids, array_column($matched_hosts, 'hostid'))) {
				continue;
			}
			if ($groupids) {
				$matched_groupids = [];
				foreach ($matched_hosts as $matched_host) {
					$matched_groupids = array_merge($matched_groupids, $matched_host['groupids'] ?? []);
				}
				if (!array_intersect($groupids, $matched_groupids)) {
					continue;
				}
			}
			if (($hostids || $groupids) && !$matched_hosts) {
				continue;
			}
			if ($is_traffic) {
				$service_name = trim((string) ($fields['service'] ?? $fields['app'] ?? $fields['appcat'] ?? $fields['catdesc'] ?? ''));
				if ($service_name !== '') {
					$available_services[$service_name] = $service_name;
				}
			}
			if ($is_traffic && $service !== '' && !$this->matchesAny($service, [
				$fields['service'] ?? '', $fields['app'] ?? '', $fields['appcat'] ?? '', $fields['catdesc'] ?? ''
			])) {
				continue;
			}
			if ($is_traffic) {
				$source_ip = trim((string) ($fields['srcip'] ?? ''));
				$destination_ip = trim((string) ($fields['dstip'] ?? ''));
				if ($source_ip !== '') {
					$available_sources[$source_ip] = $source_ip;
				}
				if ($destination_ip !== '') {
					$available_destinations[$destination_ip] = $destination_ip;
				}
			}
			if ($is_traffic && $destination !== '' && !$this->matchesAny($destination, [
				$fields['dstip'] ?? '', $fields['dstport'] ?? '', $fields['hostname'] ?? '', $fields['url'] ?? ''
			])) {
				continue;
			}
			if ($is_traffic && $source !== '' && !$this->matchesAny($source, [
				$fields['srcip'] ?? '', $fields['srcport'] ?? '', $fields['srcintf'] ?? '', $fields['interface'] ?? ''
			])) {
				continue;
			}
			$event_column_value = (string) ($fields['logdesc'] ?? trim(
					($fields['type'] ?? '').' / '.($fields['subtype'] ?? ''), ' /'
			));
			$event_values = [$event_column_value];
			if ($log_type === 'webfilter') {
				$event_values = [
					$fields['eventtype'] ?? '', $fields['catdesc'] ?? '', $fields['cat'] ?? '', $fields['error'] ?? ''
				];
			}
			if ($event !== '' && ($log_type === 'system' || $log_type === 'webfilter')
					&& !$this->matchesAny($event, $event_values)) {
				continue;
			}
			$fortigate_level = strtolower(trim((string) ($fields['level'] ?? '')));
			$severity_text = $fortigate_level !== '' ? $fortigate_level : (string) ($log['severity_text'] ?? '');
			$severity_category = $this->getSeverityCategory($severity_text, (int) ($log['severity_number'] ?? 0));
			if ($is_traffic && $action !== '') {
				$action_values = [$fields['action'] ?? ''];
				if (strtolower(trim((string) ($fields['action'] ?? ''))) === 'blocked'
						|| (strtolower(trim((string) ($fields['action'] ?? ''))) === 'close'
							&& ($fortigate_level === 'error' || $severity_category === 'error'))) {
					$action_values[] = 'Block';
				}
				if (!$this->matchesAny($action, $action_values)) {
					continue;
				}
			}
			if ($severity && !in_array($severity_category, $severity, true)) {
				continue;
			}
			$rows[] = [
				'timestamp' => (string) ($log['timestamp'] ?? ''),
				'severity' => $this->getSeverityLabel($severity_text),
				'severity_category' => $severity_category,
				'severity_number' => (string) ($log['severity_number'] ?? ''),
				'traceid' => (string) ($log['traceid'] ?? ''),
				'spanid' => (string) ($log['spanid'] ?? ''),
				'trace_flags' => (string) ($log['trace_flags'] ?? ''),
				'service_name' => (string) ($log['service_name'] ?? ''),
				'resource_schema_url' => (string) ($log['resource_schema_url'] ?? ''),
				'scope_schema_url' => (string) ($log['scope_schema_url'] ?? ''),
				'resource_attributes' => (array) ($log['resource_attributes'] ?? []),
				'scope_name' => (string) ($log['scope_name'] ?? ''),
				'scope_version' => (string) ($log['scope_version'] ?? ''),
				'scope_attributes' => (array) ($log['scope_attributes'] ?? []),
				'log_attributes' => (array) ($log['log_attributes'] ?? []),
				'event_name' => (string) ($log['event_name'] ?? ''),
				'body' => $body,
				'fields' => $fields,
				'fortigate_hosts' => $matched_hosts
			];
		}
		$total = count($rows);
		$available_services = array_values($available_services);
		natcasesort($available_services);
		$available_services = array_values($available_services);
		$available_sources = array_values($available_sources);
		natcasesort($available_sources);
		$available_sources = array_values($available_sources);
		$available_destinations = array_values($available_destinations);
		natcasesort($available_destinations);
		$available_destinations = array_values($available_destinations);

		$this->setResponse(new CControllerResponseData([
			'logs' => $rows,
			'log_type' => $log_type,
			'action_name' => $action_name,
			'error' => $error,
			'timeline' => $timeline,
			'active_tab' => CProfile::get($timeselector_options['profileIdx'].'.active', 1),
			'hostids' => $hostids,
			'groupids' => $groupids,
			'hosts_ms' => $hosts_ms,
			'groups_ms' => $groups_ms,
			'available_services' => $available_services,
			'available_sources' => $available_sources,
			'available_destinations' => $available_destinations,
			'service' => $service,
			'destination' => $destination,
			'source' => $source,
			'event' => $event,
			'action' => $action,
			'severity' => $severity,
			'search' => $search,
			'page' => $page,
			'total' => $total,
			'fetch_limit' => self::FETCH_LIMIT,
			'host_lookup_error' => $host_lookup_error
		]));
	}

	private function parseTimeSelectorValue(string $value, bool $is_from): int {
		$parser = new CRangeTimeParser();
		$parser->parse($value);

		return $parser->getDateTime($is_from)->getTimestamp();
	}

	private function getFortiGateHosts(array $serials, array $hostids = [], array $groupids = []): ?array {
		if (!$serials) {
			return [];
		}

		try {
			$params = [
				'output' => ['hostid', 'name'],
				'selectTags' => ['tag', 'value'],
				'selectGroups' => ['groupid'],
				'tags' => [[
					'tag' => 'fortigate_serial',
					'value' => '',
					'operator' => 4
				]]
			];
			if ($hostids) {
				$params['hostids'] = $hostids;
			}
			if ($groupids) {
				$params['groupids'] = $groupids;
			}
			$hosts = API::Host()->get($params);
		}
		catch (\Throwable $e) {
			return null;
		}

		$hosts_by_serial = [];
		$wanted = array_fill_keys($serials, true);
		foreach ($hosts as $host) {
			foreach ($host['tags'] ?? [] as $tag) {
				if (strtolower($tag['tag'] ?? '') !== 'fortigate_serial') {
					continue;
				}

				$serial = strtoupper(trim($tag['value'] ?? ''));
				if ($serial !== '' && isset($wanted[$serial])) {
					$hosts_by_serial[$serial][] = [
						'hostid' => $host['hostid'],
						'name' => $host['name'],
						'groupids' => array_column($host['groups'] ?? [], 'groupid')
					];
				}
			}
		}

		foreach ($hosts_by_serial as &$matched_hosts) {
			$unique_hosts = [];
			foreach ($matched_hosts as $host) {
				$unique_hosts[$host['hostid']] = $host;
			}
			$matched_hosts = array_values($unique_hosts);
		}
		unset($matched_hosts);

		return $hosts_by_serial;
	}

	private function matchesAny(string $needle, array $values): bool {
		foreach ($values as $value) {
			if ($value !== '' && stripos((string) $value, $needle) !== false) {
				return true;
			}
		}

		return false;
	}

	private function normalizeIds(array $ids): array {
		return array_values(array_unique(array_map('strval', array_filter($ids,
			static fn($id): bool => ctype_digit((string) $id) && (int) $id > 0
		))));
	}

	private function getSeverityCategory(string $severity_text, int $severity_number): string {
		$severity_text = strtolower(trim($severity_text));
		$fortigate_levels = [
			'emergency' => 'emergency', 'fatal' => 'emergency',
			'alert' => 'alert',
			'critical' => 'critical',
			'error' => 'error',
			'warn' => 'warning', 'warning' => 'warning',
			'notice' => 'notification', 'notification' => 'notification',
			'info' => 'information', 'informational' => 'information', 'information' => 'information',
			'debug' => 'debug', 'trace' => 'debug'
		];
		if (isset($fortigate_levels[$severity_text])) {
			return $fortigate_levels[$severity_text];
		}

		if ($severity_number >= 21) {
			return 'emergency';
		}
		if ($severity_number >= 17) {
			return 'error';
		}
		if ($severity_number >= 13) {
			return 'warning';
		}
		if ($severity_number >= 9) {
			return 'information';
		}
		if ($severity_number >= 1) {
			return 'debug';
		}

		return 'unspecified';
	}

	private function getSeverityLabel(string $severity_text): string {
		$labels = [
			'emergency' => \Modules\FortigateLogs\Translator::text('Emergency'), 'fatal' => \Modules\FortigateLogs\Translator::text('Emergency'),
			'alert' => \Modules\FortigateLogs\Translator::text('Alert'),
			'critical' => \Modules\FortigateLogs\Translator::text('Critical'),
			'error' => \Modules\FortigateLogs\Translator::text('Error'),
			'warn' => \Modules\FortigateLogs\Translator::text('Warning'), 'warning' => \Modules\FortigateLogs\Translator::text('Warning'),
			'notice' => \Modules\FortigateLogs\Translator::text('Notification'), 'notification' => \Modules\FortigateLogs\Translator::text('Notification'),
			'info' => \Modules\FortigateLogs\Translator::text('Information'), 'informational' => \Modules\FortigateLogs\Translator::text('Information'), 'information' => \Modules\FortigateLogs\Translator::text('Information'),
			'debug' => \Modules\FortigateLogs\Translator::text('Debug'), 'trace' => \Modules\FortigateLogs\Translator::text('Debug')
		];

		return $labels[strtolower(trim($severity_text))] ?? $severity_text;
	}

	private function parseKeyValueLog(string $body): array {
		preg_match_all('/(?:^|\\s)([A-Za-z0-9_.-]+)=("(?:\\\\.|[^"\\\\])*"|\\S+)/', $body, $matches, PREG_SET_ORDER);
		$fields = [];
		if (preg_match('/^<([0-9]{1,3})>/', $body, $priority_match)) {
			$fields['syslog.priority'] = $priority_match[1];
		}
		foreach ($matches as $match) {
			$value = $match[2];
			if (strlen($value) >= 2 && $value[0] === '"' && substr($value, -1) === '"') {
				$value = stripcslashes(substr($value, 1, -1));
			}
			$fields[$match[1]] = $value;
		}

		return $fields;
	}
}
