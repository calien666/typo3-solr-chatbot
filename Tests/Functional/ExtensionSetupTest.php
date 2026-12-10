<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\Set\SetRegistry;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

final class ExtensionSetupTest extends AbstractFunctionalTestCase
{
    #[Test]
    public function extensionIsLoaded(): void
    {
        $this->assertTrue(ExtensionManagementUtility::isLoaded('solr_chatbot'));
    }

    #[Test]
    public function siteSetDependsOnTheSolrSet(): void
    {
        $set = $this->get(SetRegistry::class)->getSet('calien/solr-chatbot');

        $this->assertNotNull($set);
        $this->assertContains('apache-solr-for-typo3/solr', $set->dependencies);
    }
}
