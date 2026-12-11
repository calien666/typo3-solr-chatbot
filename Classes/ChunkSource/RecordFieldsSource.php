<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\ChunkSource;

use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Domain\ContentElementQuery;
use Calien\SolrChatbot\Domain\ContentElementText;
use Calien\SolrChatbot\Domain\RecordChunkMapping;
use Calien\SolrChatbot\Domain\TextBlock;
use Calien\SolrChatbot\Exception\InvalidRecordChunkMappingException;
use Calien\SolrChatbot\Indexing\ChunkExtractor;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Reads the fields of the record behind a record document that its mapping names, in the language of the document.
 * The first field is the heading. With a content element relation, the related content elements the visitors of the
 * record see follow as texts of their own.
 *
 * The user groups of the context are the groups of the record's access: related content elements must be visible to
 * every visitor one of these groups admits.
 */
final readonly class RecordFieldsSource implements ChunkSourceInterface
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private PageRepository $pageRepository,
        private TcaSchemaFactory $tcaSchemaFactory,
        private ContentElementReader $contentElementReader,
        private ChunkExtractor $extractor,
    ) {}

    public function identifier(): string
    {
        return 'recordFields';
    }

    public function texts(ChunkSourceContext $context): array
    {
        $mapping = $context->mapping;
        $record = $mapping === null ? null : $this->record($mapping->table, $context->uid, $context->language);
        if ($mapping === null || $record === null) {
            return [];
        }
        $texts = [];
        $text = $this->fieldText($record, $mapping);
        if ($text !== null) {
            $texts[] = $text;
        }
        if ($mapping->contentElementRelation === '') {
            return $texts;
        }
        $freeMode = $context->language->getLanguageId() > 0 && !LanguageAspectFactory::createFromSiteLanguage($context->language)->doOverlays();
        $parentField = $this->relationField($mapping);
        $parentUid = $freeMode ? (int)($record['_LOCALIZED_UID'] ?? $record['uid']) : $context->uid;
        $elements = null;
        foreach ($this->groupSets($context->userGroups) as $userGroups) {
            $visible = $this->contentElementReader->read(new ContentElementQuery($context->language, $userGroups, $parentField, $parentUid));
            $elements = $elements === null ? $visible : $this->common($elements, $visible);
        }
        return [...$texts, ...($elements ?? [])];
    }

    /**
     * A record is shown to a visitor of any one of the frontend user groups of its access, so a related content
     * element may only be read when every such visitor sees it: one set of visitor groups per record group, of which
     * only common elements stay.
     *
     * @param list<int> $recordGroups The groups of the record's access, [0] for a public record
     * @return list<list<int>>
     */
    private function groupSets(array $recordGroups): array
    {
        $sets = [];
        foreach ($recordGroups === [] ? [0] : $recordGroups as $group) {
            $set = match (true) {
                $group > 0 => [0, -2, $group],
                $group === -2 => [0, -2],
                default => [0, -1],
            };
            $sets[implode(',', $set)] = $set;
        }
        return array_values($sets);
    }

    /**
     * @param list<ContentElementText> $elements
     * @param list<ContentElementText> $visible
     * @return list<ContentElementText> The elements of the first list whose anchor is also in the second
     */
    private function common(array $elements, array $visible): array
    {
        $anchors = array_map(static fn(ContentElementText $text): string => $text->anchor, $visible);
        return array_values(array_filter($elements, static fn(ContentElementText $text): bool => in_array($text->anchor, $anchors, true)));
    }

    /**
     * @param array<string, mixed> $record
     */
    private function fieldText(array $record, RecordChunkMapping $mapping): ?ContentElementText
    {
        $heading = '';
        $blocks = [];
        foreach ($mapping->fields as $position => $field) {
            $value = (string)($record[$field] ?? '');
            if ($position === 0) {
                $heading = trim((string)preg_replace('/\s+/u', ' ', strip_tags($value)));
                $blocks = $heading === '' ? [] : [new TextBlock($heading, true)];
                continue;
            }
            $blocks = [...$blocks, ...$this->extractor->blocks($value)];
        }
        if ($blocks === []) {
            return null;
        }
        return new ContentElementText('', $heading === '' ? [] : [$heading], $blocks);
    }

    /**
     * @return array<string, mixed>|null The record in the language, null when it is deleted or not translated
     */
    private function record(string $table, int $uid, SiteLanguage $language): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $record = $queryBuilder
            ->select('*')
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        if ($record === false || $language->getLanguageId() === 0) {
            return $record === false ? null : $record;
        }
        $aspect = LanguageAspectFactory::createFromSiteLanguage($language);
        if (!$aspect->doOverlays()) {
            $aspect = new LanguageAspect($language->getLanguageId(), $language->getLanguageId(), LanguageAspect::OVERLAYS_ON);
        }
        return $this->pageRepository->getLanguageOverlay($table, $record, $aspect);
    }

    private function relationField(RecordChunkMapping $mapping): string
    {
        $schema = $this->tcaSchemaFactory->has($mapping->table) ? $this->tcaSchemaFactory->get($mapping->table) : null;
        $configuration = $schema?->hasField($mapping->contentElementRelation) ? $schema->getField($mapping->contentElementRelation)->getConfiguration() : [];
        $foreignField = (string)($configuration['foreign_field'] ?? '');
        if (($configuration['foreign_table'] ?? '') !== 'tt_content' || preg_match('/^[a-zA-Z0-9_]+$/', $foreignField) !== 1) {
            throw new InvalidRecordChunkMappingException(
                sprintf('Field %s of table %s is no relation to tt_content with a foreign_field.', $mapping->contentElementRelation, $mapping->table),
                1796951829
            );
        }
        return $foreignField;
    }
}
