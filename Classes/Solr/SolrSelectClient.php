<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Solr;

use Calien\SolrChatbot\Domain\SolrCore;
use Calien\SolrChatbot\Exception\SolrCoreNotReachableException;
use Calien\SolrChatbot\Exception\SolrQueryFailedException;
use Psr\Http\Client\ClientExceptionInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Sends a read query to the select handler of a core with the lucene query parser, because EXT:solr's select
 * handler defaults to edismax, which ignores local params. Pass `rows` explicitly; every caller bounds its result.
 */
final readonly class SolrSelectClient
{
    public function __construct(
        private RequestFactory $requestFactory,
    ) {}

    /**
     * @param list<array{string, string}> $parameters Name and value pairs; names may repeat, like `fq`
     * @return array<mixed> Solr's `response` object with `numFound` and `docs`
     * @throws SolrCoreNotReachableException
     * @throws SolrQueryFailedException
     */
    public function select(SolrCore $core, array $parameters): array
    {
        $parameters = [['defType', 'lucene'], ...$parameters, ['wt', 'json']];
        $query = implode('&', array_map(static fn(array $pair): string => rawurlencode($pair[0]) . '=' . rawurlencode($pair[1]), $parameters));
        $options = [
            'http_errors' => false,
        ];
        if ($core->username !== '') {
            $options['auth'] = [$core->username, $core->password];
        }
        try {
            $response = $this->requestFactory->request($core->coreUri . 'select?' . $query, 'GET', $options);
        } catch (ClientExceptionInterface $exception) {
            throw new SolrCoreNotReachableException(sprintf('Solr core %s did not answer: %s', $core->name, $exception->getMessage()), 1796944028, $exception);
        }
        $result = json_decode((string)$response->getBody(), true);
        if ($response->getStatusCode() !== 200 || !is_array($result) || !is_array($result['response'] ?? null)) {
            throw new SolrQueryFailedException(sprintf('Solr core %s refused a query (HTTP %d).', $core->name, $response->getStatusCode()), 1796944029);
        }
        return $result['response'];
    }
}
