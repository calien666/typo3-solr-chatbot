<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Solr;

use Calien\SolrChatbot\Domain\SolrCore;
use Psr\Http\Client\ClientExceptionInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Reads the Solr version and the dimension of the vector field of a core. Returns null when Solr does not answer.
 */
final readonly class SolrInfoClient
{
    public function __construct(
        private RequestFactory $requestFactory,
    ) {}

    public function version(SolrCore $core): ?string
    {
        $system = $this->getJson($core, $core->solrUri . 'admin/info/system?wt=json');
        $version = $system['lucene']['solr-spec-version'] ?? null;
        return is_string($version) ? $version : null;
    }

    public function vectorDimension(SolrCore $core): ?int
    {
        $field = $this->getJson($core, $core->coreUri . 'schema/fields/vector');
        $type = $field['field']['type'] ?? null;
        if (!is_string($type)) {
            return null;
        }
        $fieldType = $this->getJson($core, $core->coreUri . 'schema/fieldtypes/' . rawurlencode($type));
        $dimension = $fieldType['fieldType']['vectorDimension'] ?? null;
        return is_numeric($dimension) ? (int)$dimension : null;
    }

    /**
     * @return array<mixed>
     */
    private function getJson(SolrCore $core, string $uri): array
    {
        $options = [
            'http_errors' => false,
        ];
        if ($core->username !== '') {
            $options['auth'] = [$core->username, $core->password];
        }
        try {
            $response = $this->requestFactory->request($uri, 'GET', $options);
        } catch (ClientExceptionInterface) {
            return [];
        }
        $decoded = json_decode((string)$response->getBody(), true);
        return $response->getStatusCode() === 200 && is_array($decoded) ? $decoded : [];
    }
}
