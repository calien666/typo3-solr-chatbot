<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Backend;

use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

final class IndexOverviewModuleRegistrationTest extends AbstractFunctionalTestCase
{
    #[Test]
    public function moduleIsASubmoduleOfTheSolrSearchModule(): void
    {
        $moduleProvider = $this->get(ModuleProvider::class);

        $this->assertTrue($moduleProvider->isModuleRegistered('searchbackend'), 'EXT:solr no longer registers searchbackend.');
        $this->assertTrue($moduleProvider->isModuleRegistered('searchbackend_chatbot'));
        $module = $moduleProvider->getModule('searchbackend_chatbot');
        $this->assertNotNull($module);
        $this->assertSame('searchbackend', $module->getParentIdentifier());
        $this->assertSame('user', $module->getAccess());
        $this->assertSame('/module/searchbackend/chatbot', $module->getPath());
        $this->assertSame('Chatbot chunks', $this->get(LanguageServiceFactory::class)->create('en')->sL($module->getTitle()));
    }
}
