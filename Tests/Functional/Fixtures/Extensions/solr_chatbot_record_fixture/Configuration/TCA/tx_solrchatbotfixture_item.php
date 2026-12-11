<?php

declare(strict_types=1);

return [
    'ctrl' => [
        'title' => 'Fixture item',
        'label' => 'title',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'enablecolumns' => [
            'disabled' => 'hidden',
            'starttime' => 'starttime',
            'endtime' => 'endtime',
            'fe_group' => 'fe_group',
        ],
    ],
    'columns' => [
        'title' => [
            'label' => 'Title',
            'config' => [
                'type' => 'input',
            ],
        ],
        'teaser' => [
            'label' => 'Teaser',
            'config' => [
                'type' => 'text',
            ],
        ],
        'bodytext' => [
            'label' => 'Text',
            'config' => [
                'type' => 'text',
                'enableRichtext' => true,
            ],
        ],
        'content_elements' => [
            'label' => 'Content elements',
            'config' => [
                'type' => 'inline',
                'foreign_table' => 'tt_content',
                'foreign_field' => 'tx_solrchatbotfixture_item',
            ],
        ],
    ],
    'types' => [
        '0' => [
            'showitem' => 'title, teaser, bodytext, content_elements',
        ],
    ],
];
