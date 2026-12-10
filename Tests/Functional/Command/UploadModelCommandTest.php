<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Functional\Command;

use ApacheSolrForTypo3\Solr\System\Cache\TwoLevelCache;
use ApacheSolrForTypo3\Solr\System\Util\SiteUtility;
use Calien\SolrChatbot\Command\UploadModelCommand;
use Calien\SolrChatbot\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use SBUERK\TYPO3\Testing\SiteHandling\SiteBasedTestTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class UploadModelCommandTest extends AbstractFunctionalTestCase
{
    use SiteBasedTestTrait;

    protected const LANGUAGE_PRESETS = [
        'EN' => [
            'id' => 0,
            'title' => 'English',
            'locale' => 'en_US.UTF-8',
        ],
        'DE' => [
            'id' => 1,
            'title' => 'Deutsch',
            'locale' => 'de_DE.UTF-8',
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if ((string)getenv('MOCK_BASE_URL') === '') {
            $this->markTestSkipped('MOCK_BASE_URL is not set; run the suite through Build/Scripts/runTests.sh.');
        }
        $this->get(RequestFactory::class)->request(getenv('MOCK_BASE_URL') . '/__admin/reset', 'POST');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Site.csv');
        $mock = parse_url((string)getenv('MOCK_BASE_URL'));
        $this->writeSiteConfiguration(
            'chatbot',
            $this->buildSiteConfiguration(1, 'http://localhost/', 'Home', [
                'dependencies' => [
                    'calien/solr-chatbot',
                ],
                'settings' => [
                    'solrChatbot' => [
                        'ollama' => [
                            'url' => 'http://ollama:11434',
                            'embeddingModel' => 'embeddinggemma',
                        ],
                    ],
                ],
                'solr_enabled_read' => true,
                'solr_scheme_read' => 'http',
                'solr_host_read' => $mock['host'] ?? '',
                'solr_port_read' => $mock['port'] ?? 80,
            ]),
            [
                array_merge($this->buildDefaultLanguageConfiguration('EN', '/'), [
                    'solr_core_read' => 'core_en',
                ]),
                array_merge($this->buildLanguageConfiguration('DE', '/de/'), [
                    'solr_core_read' => 'core_de',
                ]),
            ]
        );
    }

    protected function tearDown(): void
    {
        GeneralUtility::makeInstance(TwoLevelCache::class, 'runtime')->flush();
        SiteUtility::reset();
        parent::tearDown();
    }

    #[Test]
    public function uploadsTheModelToTheCoresOfAllLanguages(): void
    {
        $this->stubModelStore('core_en', []);
        $this->stubModelStore('core_de', []);
        $this->stubUploadAndReload();
        $commandTester = new CommandTester($this->get(UploadModelCommand::class));

        $exitCode = $commandTester->execute([
            'site' => 'chatbot',
        ]);

        $this->assertSame(Command::SUCCESS, $exitCode, $commandTester->getDisplay());
        $expectedDefinition = [
            'class' => 'dev.langchain4j.model.openai.OpenAiEmbeddingModel',
            'name' => 'language-models',
            'params' => [
                'baseUrl' => 'http://ollama:11434/v1',
                'apiKey' => 'ollama',
                'modelName' => 'embeddinggemma',
            ],
        ];
        foreach (['core_en', 'core_de'] as $core) {
            $uploads = $this->findRequests('PUT', '/solr/' . $core . '/schema/text-to-vector-model-store');
            $this->assertCount(1, $uploads, $core);
            $this->assertSame($expectedDefinition, json_decode($uploads[0]['body'], true), $core);
            $this->assertCount(1, $this->findRequests('GET', '/solr/admin/cores?action=RELOAD&core=' . $core), $core);
        }
        $this->assertSame([], $this->findRequests('DELETE', '/solr/core_en/schema/text-to-vector-model-store/language-models'));
    }

    #[Test]
    public function existingModelIsReplaced(): void
    {
        $this->stubModelStore('core_en', [
            [
                'name' => 'language-models',
                'class' => 'dev.langchain4j.model.openai.OpenAiEmbeddingModel',
                'params' => [
                    'baseUrl' => 'http://ollama:11434/v1',
                    'modelName' => 'nomic-embed-text',
                ],
            ],
        ]);
        $this->stubModelStore('core_de', []);
        $this->stubUploadAndReload();
        $commandTester = new CommandTester($this->get(UploadModelCommand::class));

        $exitCode = $commandTester->execute([
            'site' => 'chatbot',
        ]);

        $this->assertSame(Command::SUCCESS, $exitCode, $commandTester->getDisplay());
        $deletes = $this->findRequests('DELETE', '/solr/core_en/schema/text-to-vector-model-store/language-models');
        $this->assertCount(1, $deletes);
        $uploads = $this->findRequests('PUT', '/solr/core_en/schema/text-to-vector-model-store');
        $this->assertCount(1, $uploads);
        $this->assertGreaterThan($deletes[0]['loggedDate'], $uploads[0]['loggedDate']);
        $this->assertStringContainsString('full reindex', $commandTester->getDisplay());
    }

    #[Test]
    public function missingModelStoreFailsNamingTheCore(): void
    {
        $this->stubModelStore('core_en', []);
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/core_de/schema/text-to-vector-model-store',
        ], [
            'status' => 404,
        ]);
        $this->stubUploadAndReload();
        $commandTester = new CommandTester($this->get(UploadModelCommand::class));

        $exitCode = $commandTester->execute([
            'site' => 'chatbot',
        ]);

        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('core_de', $commandTester->getDisplay());
        $this->assertSame([], $this->findRequests('PUT', '/solr/core_de/schema/text-to-vector-model-store'));
    }

    /**
     * @param list<array<string, mixed>> $models
     */
    private function stubModelStore(string $core, array $models): void
    {
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/' . $core . '/schema/text-to-vector-model-store',
        ], [
            'status' => 200,
            'jsonBody' => [
                'responseHeader' => [
                    'status' => 0,
                ],
                'models' => $models,
            ],
        ]);
    }

    private function stubUploadAndReload(): void
    {
        $this->stub([
            'method' => 'DELETE',
            'urlPathPattern' => '/solr/[a-z_]+/schema/text-to-vector-model-store/language-models',
        ], [
            'status' => 200,
        ]);
        $this->stub([
            'method' => 'PUT',
            'urlPathPattern' => '/solr/[a-z_]+/schema/text-to-vector-model-store',
            'headers' => [
                'Content-Type' => [
                    'contains' => 'application/json',
                ],
            ],
        ], [
            'status' => 200,
        ]);
        $this->stub([
            'method' => 'GET',
            'urlPath' => '/solr/admin/cores',
            'queryParameters' => [
                'action' => [
                    'equalTo' => 'RELOAD',
                ],
            ],
        ], [
            'status' => 200,
        ]);
    }

    /**
     * @param array<string, mixed> $request
     * @param array<string, mixed> $response
     */
    private function stub(array $request, array $response): void
    {
        $this->get(RequestFactory::class)->request(getenv('MOCK_BASE_URL') . '/__admin/mappings', 'POST', [
            'json' => [
                'request' => $request,
                'response' => $response,
            ],
        ]);
    }

    /**
     * @return list<array{body: string, loggedDate: int}>
     */
    private function findRequests(string $method, string $url): array
    {
        $response = $this->get(RequestFactory::class)->request(getenv('MOCK_BASE_URL') . '/__admin/requests/find', 'POST', [
            'json' => [
                'method' => $method,
                'url' => $url,
            ],
        ]);
        $decoded = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);
        $this->assertIsArray($decoded['requests']);
        $requests = [];
        foreach ($decoded['requests'] as $request) {
            $this->assertIsArray($request);
            $requests[] = [
                'body' => (string)($request['body'] ?? ''),
                'loggedDate' => (int)($request['loggedDate'] ?? 0),
            ];
        }
        return $requests;
    }
}
