<?php

namespace Modules\FortigateLogs\Actions;

use API,
	CController,
	CControllerResponseData;

class FortiGateTrace extends CController {
	private const FETCH_LIMIT = 5000;
	private const SEARCH_WINDOW = 86400;

	public function init(): void {
		$this->disableCsrfValidation();
	}

	protected function checkInput(): bool {
		$ret = $this->validateInput([
			'serial' => 'string',
			'vdom' => 'string',
			'sessionid' => 'string',
			'timestamp' => 'ge 1'
		]);

		if ($ret) {
			$ret = trim($this->getInput('serial', '')) !== ''
				&& preg_match('/^\d+$/D', $this->getInput('sessionid', '')) === 1;
		}

		return $ret;
	}

	protected function checkPermissions(): bool {
		return true;
	}

	protected function doAction(): void {
		$serial = strtoupper(trim($this->getInput('serial')));
		$vdom = trim($this->getInput('vdom', ''));
		$session_id = $this->getInput('sessionid');
		$anchor = (int) $this->getInput('timestamp');
		$params = [
			'output' => 'extend',
			'time_from' => max(0, $anchor - self::SEARCH_WINDOW),
			'time_till' => $anchor + self::SEARCH_WINDOW,
			'sortfield' => 'timestamp',
			'sortorder' => 'ASC',
			'limit' => self::FETCH_LIMIT,
			'search' => ['body' => 'sessionid='.$session_id]
		];

		$error = '';
		$previous_error_handler = null;
		set_error_handler(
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
			$error = \Modules\FortigateLogs\Translator::text('Could not retrieve APM logs for this session. Check the user permissions and telemetry data source.');
		}
		finally {
			restore_error_handler();
		}

		$trace = [];
		foreach ($logs as $log) {
			$body = (string) ($log['body'] ?? '');
			$fields = $this->parseKeyValueLog($body);
			if (strtoupper($fields['devid'] ?? '') !== $serial
					|| (string) ($fields['sessionid'] ?? '') !== $session_id
					|| ($vdom !== '' && (string) ($fields['vd'] ?? '') !== $vdom)) {
				continue;
			}

			$trace[] = [
				'timestamp' => $this->getLogTimestamp($fields, (string) ($log['timestamp'] ?? '')),
				'fields' => $fields
			];
		}

		usort($trace, static fn(array $left, array $right): int => $left['timestamp'] <=> $right['timestamp']);

		$this->setResponse(new CControllerResponseData([
			'serial' => $serial,
			'vdom' => $vdom,
			'sessionid' => $session_id,
			'anchor' => $anchor,
			'trace' => $trace,
			'error' => $error,
			'fetch_limit' => self::FETCH_LIMIT
		]));
	}

	private function getLogTimestamp(array $fields, string $fallback): int {
		$date = trim((string) ($fields['date'] ?? ''));
		$time = trim((string) ($fields['time'] ?? ''));
		$timezone = trim((string) ($fields['tz'] ?? ''));
		if ($date !== '' && $time !== '' && preg_match('/^[+-]\d{4}$/D', $timezone) === 1) {
			$local_timestamp = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s O', $date.' '.$time.' '.$timezone);
			if ($local_timestamp !== false) {
				return $local_timestamp->getTimestamp();
			}
		}

		$timestamp = (string) ($fields['eventtime'] ?? $fallback);
		if (ctype_digit($timestamp)) {
			return (int) (strlen($timestamp) > 10 ? substr($timestamp, 0, 10) : $timestamp);
		}

		$parsed = strtotime($timestamp);
		if ($parsed !== false) {
			return $parsed;
		}

		$log_time = trim($date.' '.$time);
		$parsed = $log_time !== '' ? strtotime($log_time) : false;

		return $parsed === false ? 0 : $parsed;
	}

	private function parseKeyValueLog(string $body): array {
		preg_match_all('/(?:^|\\s)([A-Za-z0-9_.-]+)=((?:"(?:\\\\.|[^"\\\\])*")|\\S+)/', $body, $matches, PREG_SET_ORDER);
		$fields = [];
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
