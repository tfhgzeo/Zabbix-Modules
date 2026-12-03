<?php

namespace Modules\FortigateLogs\Actions;

class FortiGateWebFilterLogs extends FortiGateLogs {
	protected function getSelectedLogType(): string {
		return 'webfilter';
	}

	protected function matchesSelectedLog(array $fields): bool {
		return strtolower((string) ($fields['type'] ?? '')) === 'utm'
			&& strtolower((string) ($fields['subtype'] ?? '')) === 'webfilter';
	}
}
