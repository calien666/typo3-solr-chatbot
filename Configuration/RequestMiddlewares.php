<?php

declare(strict_types=1);

use Calien\SolrChatbot\Middleware\ChatbotMiddleware;
use Calien\SolrChatbot\Middleware\IndexingResponseCaptureMiddleware;

return [
    'frontend' => [
        'calien/solr-chatbot/chatbot' => [
            'target' => ChatbotMiddleware::class,
            'after' => [
                'typo3/cms-frontend/site',
                'typo3/cms-frontend/authentication',
            ],
            'before' => [
                'typo3/cms-frontend/page-resolver',
            ],
        ],
        'calien/solr-chatbot/indexing-response-capture' => [
            'target' => IndexingResponseCaptureMiddleware::class,
            'after' => [
                'apache-solr-for-typo3/indexing',
            ],
            'before' => [
                'typo3/cms-frontend/content-length-headers',
            ],
        ],
    ],
];
