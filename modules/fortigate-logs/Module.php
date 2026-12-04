<?php

namespace Modules\FortigateLogs;

use APP,
    CMenuItem,
    Zabbix\Core\CModule;

require_once __DIR__.'/includes/Translator.php';

class Module extends CModule {
	public function getName(): string {
		return Translator::text(parent::getName());
	}

	public function getDescription(): string {
		return Translator::text(parent::getDescription());
	}

	public function init(): void {
		APP::Component()->get('menu.main')
			->findOrAdd(\Modules\FortigateLogs\Translator::text('Analyzer'))
			->setIcon(ZBX_ICON_APM)
			->getSubmenu()
			->add((new CMenuItem(\Modules\FortigateLogs\Translator::text('Traffic Logs')))->setAction('fortigate.traffic'))
			->add((new CMenuItem(\Modules\FortigateLogs\Translator::text('Web Filter Logs')))->setAction('fortigate.webfilter'))
			->add((new CMenuItem(\Modules\FortigateLogs\Translator::text('Event System Logs')))->setAction('fortigate.system'));
	}
}
