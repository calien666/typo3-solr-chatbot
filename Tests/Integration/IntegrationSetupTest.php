<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Integration;

use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Proves that integration tests reach the Solr 10.0 and Ollama services started by runTests.sh.
 */
final class IntegrationSetupTest extends AbstractFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('SOLR_HOST') === '' || (string)getenv('OLLAMA_URL') === '') {
            $this->markTestSkipped('SOLR_HOST and OLLAMA_URL are not set; run the suite through Build/Scripts/runTests.sh.');
        }
    }

    #[Test]
    public function solrRunsVersionTenZero(): void
    {
        $response = $this->get(RequestFactory::class)->request($this->solrUrl('admin/info/system?wt=json'));
        $system = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertStringStartsWith('10.0.', $system['lucene']['solr-spec-version']);
    }

    #[Test]
    public function solrProvidesTheLanguageModelsStore(): void
    {
        $response = $this->get(RequestFactory::class)->request($this->solrUrl('core_de/schema/text-to-vector-model-store'));

        $this->assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function ollamaServesThePinnedModels(): void
    {
        $response = $this->get(RequestFactory::class)->request(getenv('OLLAMA_URL') . '/api/tags');
        $tags = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertContains(getenv('OLLAMA_EMBEDDING_MODEL'), array_column($tags['models'], 'name'));
        $this->assertContains(getenv('OLLAMA_CHAT_MODEL'), array_column($tags['models'], 'name'));
    }

    private function solrUrl(string $path): string
    {
        return sprintf('http://%s:%s/solr/%s', getenv('SOLR_HOST'), getenv('SOLR_PORT'), $path);
    }
}
