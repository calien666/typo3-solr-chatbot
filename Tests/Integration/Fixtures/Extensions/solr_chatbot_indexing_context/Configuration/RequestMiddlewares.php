<?php

declare(strict_types=1);

use Calien\SolrChatbot\Tests\Integration\Fixtures\AddTestingContext;

return [
    'frontend' => [
        'calien/solr-chatbot-indexing-context/add-testing-context' => [
            'target' => AddTestingContext::class,
            'before' => [
                'typo3/json-response/frontend-user-authentication',
                'typo3/json-response/backend-user-authentication',
            ],
        ],
    ],
];
