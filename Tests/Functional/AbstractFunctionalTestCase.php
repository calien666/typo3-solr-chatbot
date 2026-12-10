<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional;

use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Base of every functional test of this extension: loads EXT:solr with the core extensions it requires.
 */
abstract class AbstractFunctionalTestCase extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'extbase',
        'fluid',
        'frontend',
        'reports',
        'scheduler',
        'tstemplate',
    ];

    protected array $testExtensionsToLoad = [
        'apache-solr-for-typo3/solr',
        'calien/solr-chatbot',
    ];
}
