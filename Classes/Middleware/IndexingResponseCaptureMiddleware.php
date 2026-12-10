<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Middleware;

use ApacheSolrForTypo3\Solr\IndexQueue\IndexingInstructions;
use Calien\SolrChatbot\Indexing\CapturedPageHtml;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Frontend\Page\PageInformation;

/**
 * Captures the rendered HTML of a page EXT:solr indexes. Runs inside apache-solr-for-typo3/indexing, so the HTML is
 * captured before EXT:solr dispatches its document events; other requests pass untouched.
 */
final readonly class IndexingResponseCaptureMiddleware implements MiddlewareInterface
{
    public function __construct(
        private CapturedPageHtml $capturedPageHtml,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $instructions = $request->getAttribute('solr.indexingInstructions');
        $response = $handler->handle($request);
        if (!$instructions instanceof IndexingInstructions || $instructions->getAction() !== IndexingInstructions::ACTION_INDEX_PAGE) {
            return $response;
        }
        $pageInformation = $request->getAttribute('frontend.page.information');
        $language = $request->getAttribute('language');
        if ($pageInformation instanceof PageInformation && $language instanceof SiteLanguage) {
            $this->capturedPageHtml->remember($pageInformation->getId(), $language->getLanguageId(), (string)$response->getBody());
        }
        return $response;
    }
}
