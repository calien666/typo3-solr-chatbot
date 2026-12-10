<?php

declare(strict_types=1);

use Calien\SolrChatbot\Backend\IndexOverviewController;

return [
    'searchbackend_chatbot' => [
        'parent' => 'searchbackend',
        'position' => [
            'after' => 'searchbackend_indexadministration',
        ],
        'access' => 'user',
        'path' => '/module/searchbackend/chatbot',
        'iconIdentifier' => 'extensions-solr-module-info',
        'labels' => 'solr_chatbot.module',
        'routes' => [
            '_default' => [
                'target' => IndexOverviewController::class . '::handleRequest',
            ],
        ],
    ],
];
