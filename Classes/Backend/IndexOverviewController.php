<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Backend;

use Calien\SolrChatbot\Domain\OverviewSelection;
use Calien\SolrChatbot\Exception\SolrCoreNotReachableException;
use Calien\SolrChatbot\Exception\SolrQueryFailedException;
use Calien\SolrChatbot\Overview\IndexOverviewService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDownButton;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Module "Chatbot chunks" below EXT:solr's search module: the page documents and chunks of the selected page and,
 * for a site root, the chunk coverage of the site. Read-only.
 */
#[AsController]
final readonly class IndexOverviewController
{
    public function __construct(
        private ModuleTemplateFactory $moduleTemplateFactory,
        private IndexOverviewService $overviewService,
        private SiteFinder $siteFinder,
        private ComponentFactory $componentFactory,
        private IconFactory $iconFactory,
        private UriBuilder $uriBuilder,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $pageUid = (int)($query['id'] ?? 0);
        $view = $this->moduleTemplateFactory->create($request);
        $pageRecord = $pageUid > 0 ? BackendUtility::readPageAccess($pageUid, $this->backendUser()->getPagePermsClause(Permission::PAGE_SHOW)) : false;
        if (!is_array($pageRecord) || $pageRecord === []) {
            return $view->renderResponse('IndexOverview');
        }
        $view->getDocHeaderComponent()->setPageBreadcrumb($pageRecord);
        try {
            $site = $this->siteFinder->getSiteByPageId($pageUid);
        } catch (SiteNotFoundException) {
            $view->assign('noSite', true);
            return $view->renderResponse('IndexOverview');
        }
        $languages = $site->getAvailableLanguages($this->backendUser(), false, $pageUid);
        $language = $languages[(int)($query['language'] ?? 0)] ?? reset($languages);
        if (!$language instanceof SiteLanguage) {
            $view->assign('noSite', true);
            return $view->renderResponse('IndexOverview');
        }
        $selection = new OverviewSelection(
            $pageUid,
            $language->getLanguageId(),
            (string)($query['document'] ?? ''),
            max(1, (int)($query['chunkPage'] ?? 1)),
            max(1, (int)($query['listPage'] ?? 1)),
        );
        $view->getDocHeaderComponent()->setLanguageSelector($this->languageSelector($languages, $language, $pageUid));
        $view->assignMultiple([
            'pageRecord' => $pageRecord,
            'language' => $language,
            'selection' => $selection,
        ]);
        try {
            $view->assign('pageOverview', $this->overviewService->page($site, $selection));
            if ((bool)($pageRecord['is_siteroot'] ?? false)) {
                $view->assign('siteOverview', $this->overviewService->site($site, $selection));
            }
        } catch (SolrCoreNotReachableException|SolrQueryFailedException $exception) {
            $view->assign('solrError', $exception->getMessage());
        }
        return $view->renderResponse('IndexOverview');
    }

    /**
     * @param array<int, SiteLanguage> $languages
     */
    private function languageSelector(array $languages, SiteLanguage $selected, int $pageUid): DropDownButton
    {
        $selector = $this->componentFactory->createDropDownButton()
            ->setLabel($selected->getTitle())
            ->setIcon($this->iconFactory->getIcon($selected->getFlagIdentifier()))
            ->setShowLabelText(true)
            ->setShowActiveLabelText(true);
        foreach ($languages as $language) {
            $selector->addItem(
                $this->componentFactory->createDropDownRadio()
                    ->setLabel($language->getTitle())
                    ->setIcon($this->iconFactory->getIcon($language->getFlagIdentifier()))
                    ->setActive($language->getLanguageId() === $selected->getLanguageId())
                    ->setHref((string)$this->uriBuilder->buildUriFromRoute('searchbackend_chatbot', [
                        'id' => $pageUid,
                        'language' => $language->getLanguageId(),
                    ]))
            );
        }
        return $selector;
    }

    private function backendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
