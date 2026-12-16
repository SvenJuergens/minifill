<?php

declare(strict_types=1);

use SvenJuergens\Minifill\Resource\Driver\MinifillDriver;

defined('TYPO3') or die();

(static function (): void {
    // ExtensionConfiguration->get() writes settings.php when the extension has no entry there yet.
    // That must not happen while booting, the file may be read-only.
    $configuration = $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['minifill'] ?? [];

    if (!empty($configuration['enabled']) && trim((string)($configuration['domain'] ?? '')) !== '') {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['fal']['registeredDrivers']['Local']['class'] = MinifillDriver::class;
    }
})();
