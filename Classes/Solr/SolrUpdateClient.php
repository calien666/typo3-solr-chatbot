<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Solr;

use Calien\SolrChatbot\Domain\SolrCore;
use Calien\SolrChatbot\Exception\DocumentsNotWrittenException;
use Psr\Http\Client\ClientExceptionInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Sends JSON update requests to a Solr core, with the credentials of EXT:solr's write connection.
 */
final readonly class SolrUpdateClient
{
    public function __construct(
        private RequestFactory $requestFactory,
    ) {}

    /**
     * @param array<mixed> $body Documents to add, or a JSON update command such as ['delete' => ['query' => …]]
     * @param array<string, string> $parameters Query parameters of the update request
     */
    public function update(SolrCore $core, array $body, array $parameters = []): void
    {
        $uri = $core->coreUri . 'update' . ($parameters === [] ? '' : '?' . http_build_query($parameters));
        $options = [
            'http_errors' => false,
            'json' => $body,
        ];
        if ($core->username !== '') {
            $options['auth'] = [$core->username, $core->password];
        }
        try {
            $status = $this->requestFactory->request($uri, 'POST', $options)->getStatusCode();
        } catch (ClientExceptionInterface $exception) {
            throw new DocumentsNotWrittenException(sprintf('Solr core %s did not answer: %s', $core->name, $exception->getMessage()), 1796940900, $exception);
        }
        if ($status !== 200) {
            throw new DocumentsNotWrittenException(sprintf('Solr core %s refused the update (HTTP %d).', $core->name, $status), 1796940865);
        }
    }
}
