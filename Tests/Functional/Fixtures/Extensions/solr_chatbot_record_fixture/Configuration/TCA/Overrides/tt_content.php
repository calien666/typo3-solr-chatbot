<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

(static function (): void {
    $newColumnsArray = [
        'tx_solrchatbotfixture_item' => [
            'label' => 'Fixture item',
            'config' => [
                'type' => 'number',
            ],
        ],
    ];
    ExtensionManagementUtility::addTCAcolumns('tt_content', $newColumnsArray);
})();
