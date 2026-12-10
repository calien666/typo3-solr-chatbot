<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Integration\Fixtures;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * Gives frontend requests that do not come from executeFrontendSubRequest(), such as EXT:solr's indexing
 * sub-requests, the empty testing context the testing framework's json_response middlewares require.
 */
final class AddTestingContext implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getAttribute('typo3.testing.context') === null) {
            $request = $request->withAttribute('typo3.testing.context', new InternalRequestContext());
        }
        return $handler->handle($request);
    }
}
