<?php

namespace Modules\FortigateLogs\Actions;

class FortiGateTrafficLogs extends FortiGateLogs {
	protected function getSelectedLogType(): string {
		return 'traffic';
	}

	protected function matchesSelectedLog(array $fields): bool {
		return strtolower((string) ($fields['type'] ?? '')) === 'traffic';
	}
}
