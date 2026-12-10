<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Indexing;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;

/**
 * Hands the HTML of the page EXT:solr is indexing from IndexingResponseCaptureMiddleware to the listeners of the
 * same indexing request. Lives in the runtime cache, so it never outlasts the request.
 */
final readonly class CapturedPageHtml
{
    public function __construct(
        #[Autowire(service: 'cache.runtime')]
        private FrontendInterface $runtimeCache,
    ) {}

    public function remember(int $pageUid, int $languageId, string $html): void
    {
        $this->runtimeCache->set($this->identifier($pageUid, $languageId), $html);
    }

    /**
     * Returns the captured HTML once; a second call for the same page and language returns null.
     */
    public function take(int $pageUid, int $languageId): ?string
    {
        $identifier = $this->identifier($pageUid, $languageId);
        $html = $this->runtimeCache->get($identifier);
        $this->runtimeCache->remove($identifier);
        return is_string($html) ? $html : null;
    }

    private function identifier(int $pageUid, int $languageId): string
    {
        return sprintf('solr_chatbot_page_html_%d_%d', $pageUid, $languageId);
    }
}
