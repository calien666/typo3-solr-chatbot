<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\ChunkSource;

use Calien\SolrChatbot\Domain\ContentElementQuery;
use Calien\SolrChatbot\Domain\ContentElementText;
use Calien\SolrChatbot\Domain\TextBlock;
use Calien\SolrChatbot\Indexing\ChunkExtractor;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\EndTimeRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendGroupRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\StartTimeRestriction;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * Reads the text of content element records the way the frontend shows them to a visitor: in the language with its
 * overlays and fallbacks, without hidden, scheduled or expired elements and only with the elements the visitor's
 * user groups may see. The anchor is `c<uid>` as fluid_styled_content renders it. Children of an EXT:container
 * element follow their container, whose header starts their heading path.
 */
final readonly class ContentElementReader
{
    private const HIDDEN_HEADER_LAYOUT = 100;

    public function __construct(
        private ConnectionPool $connectionPool,
        private PageRepository $pageRepository,
        private TcaSchemaFactory $tcaSchemaFactory,
        private ChunkExtractor $extractor,
    ) {}

    /**
     * @return list<ContentElementText>
     */
    public function read(ContentElementQuery $query): array
    {
        $rows = $this->rows($query);
        $children = [];
        $topLevel = [];
        $withContainers = $this->tcaSchemaFactory->get('tt_content')->hasField('tx_container_parent');
        $uidOf = [];
        foreach ($rows as $row) {
            $uidOf[(int)$row['uid']] = (int)$row['uid'];
            $uidOf[(int)($row['_LOCALIZED_UID'] ?? $row['uid'])] = (int)$row['uid'];
        }
        foreach ($rows as $row) {
            $parent = $withContainers ? (int)($row['tx_container_parent'] ?? 0) : 0;
            if ($parent === 0) {
                if ($query->colPos === [] || in_array((int)$row['colPos'], $query->colPos, true)) {
                    $topLevel[] = $row;
                }
            } elseif (isset($uidOf[$parent])) {
                $children[$uidOf[$parent]][] = $row;
            }
        }
        $texts = [];
        foreach ($topLevel as $row) {
            $this->addTexts($row, [], $children, $query, $texts);
        }
        return $texts;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $headingPrefix Headers of the enclosing containers
     * @param array<int, list<array<string, mixed>>> $children
     * @param list<ContentElementText> $texts
     */
    private function addTexts(array $row, array $headingPrefix, array $children, ContentElementQuery $query, array &$texts): void
    {
        $uid = (int)$row['uid'];
        $header = $this->shownHeader($row);
        $text = $this->text($row, $headingPrefix, isset($children[$uid]), $query);
        if ($text !== null) {
            $texts[] = $text;
        }
        foreach ($children[$uid] ?? [] as $child) {
            $this->addTexts($child, $header === '' ? $headingPrefix : [...$headingPrefix, $header], $children, $query, $texts);
        }
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $headingPrefix
     */
    private function text(array $row, array $headingPrefix, bool $isContainer, ContentElementQuery $query): ?ContentElementText
    {
        $type = (string)($row['CType'] ?? '');
        if ($type === 'div') {
            return null;
        }
        $header = $this->shownHeader($row);
        $blocks = $header === '' ? [] : [new TextBlock($header, true)];
        $subheader = trim((string)($row['subheader'] ?? ''));
        if ($subheader !== '') {
            $blocks[] = new TextBlock($subheader, false);
        }
        $blocks = [...$blocks, ...$this->bodyBlocks($row, $type)];
        foreach ($query->typeFields[$type] ?? [] as $field) {
            $blocks = [...$blocks, ...$this->extractor->blocks((string)($row[$field] ?? ''))];
        }
        if ($blocks === [] || ($isContainer && count($blocks) === 1 && $blocks[0]->isHeading)) {
            return null;
        }
        return new ContentElementText('c' . $row['uid'], $header === '' ? $headingPrefix : [...$headingPrefix, $header], $blocks);
    }

    /**
     * @param array<string, mixed> $row
     * @return list<TextBlock>
     */
    private function bodyBlocks(array $row, string $type): array
    {
        $bodytext = (string)($row['bodytext'] ?? '');
        if ($type !== 'table' && $type !== 'bullets') {
            return $this->extractor->blocks($bodytext);
        }
        $blocks = [];
        foreach (preg_split('/\R/u', $bodytext) ?: [] as $line) {
            $text = $type === 'table' ? $this->tableRow($line, $row) : $this->bullet($line, $row);
            if ($text !== '') {
                $blocks[] = new TextBlock($text, false);
            }
        }
        return $blocks;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function tableRow(string $line, array $row): string
    {
        $delimiter = chr((int)($row['table_delimiter'] ?? 124) ?: 124);
        $enclosure = (int)($row['table_enclosure'] ?? 0);
        $cells = $enclosure > 0 ? str_getcsv($line, $delimiter, chr($enclosure), '') : explode($delimiter, $line);
        $texts = [];
        foreach ($cells as $cell) {
            $texts[] = $this->plain((string)$cell);
        }
        return trim(implode(' | ', $texts), ' |');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function bullet(string $line, array $row): string
    {
        if ((int)($row['bullets_type'] ?? 0) === 2) {
            return trim(implode(': ', array_map($this->plain(...), explode('|', $line, 2))), ': ');
        }
        return $this->plain($line);
    }

    private function plain(string $html): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', strip_tags($html)));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function shownHeader(array $row): string
    {
        if ((int)($row['header_layout'] ?? 0) === self::HIDDEN_HEADER_LAYOUT) {
            return '';
        }
        return trim((string)($row['header'] ?? ''));
    }

    /**
     * @return list<array<string, mixed>> The visible elements in the language, overlaid, by column and sorting
     */
    private function rows(ContentElementQuery $query): array
    {
        $aspect = LanguageAspectFactory::createFromSiteLanguage($query->language);
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new HiddenRestriction())
            ->add(new StartTimeRestriction($GLOBALS['EXEC_TIME'] ?? time()))
            ->add(new EndTimeRestriction($GLOBALS['EXEC_TIME'] ?? time()))
            ->add(new FrontendGroupRestriction($query->userGroups));
        $result = $queryBuilder
            ->select('*')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq($query->parentField, $queryBuilder->createNamedParameter($query->parentUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('sys_language_uid', $queryBuilder->createNamedParameter(
                    [$aspect->doOverlays() ? 0 : $aspect->getContentId(), -1],
                    Connection::PARAM_INT_ARRAY
                ))
            )
            ->orderBy('colPos')
            ->addOrderBy('sorting')
            ->executeQuery();
        $rows = [];
        while ($row = $result->fetchAssociative()) {
            $row = $aspect->doOverlays() ? $this->pageRepository->getLanguageOverlay('tt_content', $row, $aspect) : $row;
            if ($row !== null) {
                $rows[] = $row;
            }
        }
        return $rows;
    }
}
