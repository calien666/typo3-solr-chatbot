<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Proves that functional tests reach the shared WireMock server started by runTests.sh, and skip without it.
 */
final class WireMockSetupTest extends AbstractFunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('MOCK_BASE_URL') === '') {
            $this->markTestSkipped('MOCK_BASE_URL is not set; run the suite through Build/Scripts/runTests.sh.');
        }
    }

    #[Test]
    public function mockServerAnswersItsHealthEndpoint(): void
    {
        $response = $this->get(RequestFactory::class)->request(getenv('MOCK_BASE_URL') . '/__admin/health');

        $this->assertSame(200, $response->getStatusCode());
    }
}
