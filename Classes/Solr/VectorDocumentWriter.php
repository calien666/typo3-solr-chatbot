<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Solr;

use Calien\SolrChatbot\Domain\SolrCore;
use Calien\SolrChatbot\Exception\DocumentsNotWrittenException;
use Psr\Http\Client\ClientExceptionInterface;
use Solarium\QueryType\Update\Query\Document;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Writes documents of this extension through Solr's textToVector update chain, so Solr embeds their
 * vectorContent. Get the core from SolrCoreResolver; it carries EXT:solr's write connection.
 */
#[Autoconfigure(public: true)]
final readonly class VectorDocumentWriter
{
    public function __construct(
        private RequestFactory $requestFactory,
    ) {}

    /**
     * @param list<Document> $documents
     */
    public function write(SolrCore $core, array $documents): void
    {
        $fields = [];
        foreach ($documents as $document) {
            $fields[] = $document->getFields();
        }
        $options = [
            'http_errors' => false,
            'json' => $fields,
        ];
        if ($core->username !== '') {
            $options['auth'] = [$core->username, $core->password];
        }
        try {
            $status = $this->requestFactory->request($core->coreUri . 'update?update.chain=textToVector', 'POST', $options)->getStatusCode();
        } catch (ClientExceptionInterface $exception) {
            throw new DocumentsNotWrittenException(sprintf('Solr core %s did not answer: %s', $core->name, $exception->getMessage()), 1796940900, $exception);
        }
        if ($status !== 200) {
            throw new DocumentsNotWrittenException(sprintf('Solr core %s refused the documents (HTTP %d).', $core->name, $status), 1796940865);
        }
    }
}
