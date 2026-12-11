<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

(static function (): void {
    $newColumnsArray = [
        'table_delimiter' => [
            'label' => 'Table delimiter',
            'config' => [
                'type' => 'number',
                'default' => 124,
            ],
        ],
        'table_enclosure' => [
            'label' => 'Table enclosure',
            'config' => [
                'type' => 'number',
            ],
        ],
        'bullets_type' => [
            'label' => 'Bullets type',
            'config' => [
                'type' => 'number',
            ],
        ],
        'tx_container_parent' => [
            'label' => 'Container',
            'config' => [
                'type' => 'number',
            ],
        ],
        'tx_fixture_answer' => [
            'label' => 'Answer',
            'config' => [
                'type' => 'text',
            ],
        ],
    ];
    ExtensionManagementUtility::addTCAcolumns('tt_content', $newColumnsArray);
})();
