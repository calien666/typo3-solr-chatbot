<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Indexing;

use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Exception\InvalidRecordChunkMappingException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Schema\Capability\LanguageAwareSchemaCapability;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * Reads the date of the content of a page or record that is being chunked, from its row in the language being indexed,
 * else from its row in the default language: a page's "last updated" date, else its last change of content; a record's
 * `dateField` of its mapping.
 */
final readonly class ChunkDateResolver
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private TcaSchemaFactory $tcaSchemaFactory,
        private ContentDateParser $parser,
    ) {}

    /**
     * @return \DateTimeImmutable|null null when the page or record has no date
     * @throws InvalidRecordChunkMappingException when the date field of the mapping is no column of its table
     */
    public function resolve(ChunkSourceContext $context): ?\DateTimeImmutable
    {
        if ($context->table === 'pages') {
            return $this->pageDate($context->uid, $context->language->getLanguageId());
        }
        $field = $context->mapping->dateField ?? '';
        if ($field === '') {
            return null;
        }
        $table = $context->mapping->table ?? $context->table;
        if (!$this->tcaSchemaFactory->has($table) || !$this->tcaSchemaFactory->get($table)->hasField($field)) {
            throw new InvalidRecordChunkMappingException(sprintf('The date field %s is no column of table %s.', $field, $table), 1797031682);
        }
        return $this->parser->parse($this->column($table, $field, $context->uid, $context->language->getLanguageId()));
    }

    private function pageDate(int $uid, int $languageId): ?\DateTimeImmutable
    {
        return $this->parser->parse($this->column('pages', 'lastUpdated', $uid, $languageId))
            ?? $this->parser->parse($this->column('pages', 'SYS_LASTCHANGED', $uid, $languageId));
    }

    /**
     * @return mixed The value of the translation of the row, else of the row itself; null when neither has one
     */
    private function column(string $table, string $field, int $uid, int $languageId): mixed
    {
        $schema = $this->tcaSchemaFactory->has($table) ? $this->tcaSchemaFactory->get($table) : null;
        if ($languageId > 0 && $schema !== null && $schema->isLanguageAware()) {
            /** @var LanguageAwareSchemaCapability $language */
            $language = $schema->getCapability(TcaSchemaCapability::Language);
            $translated = $this->value($table, $field, [
                $language->getTranslationOriginPointerField()->getName() => $uid,
                $language->getLanguageField()->getName() => $languageId,
            ]);
            if ($translated !== null && $translated !== '' && $translated !== 0 && $translated !== '0') {
                return $translated;
            }
        }
        return $this->value($table, $field, ['uid' => $uid]);
    }

    /**
     * @param array<string, int> $conditions
     */
    private function value(string $table, string $field, array $conditions): mixed
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $queryBuilder->select($field)->from($table)->setMaxResults(1);
        foreach ($conditions as $column => $value) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq($column, $queryBuilder->createNamedParameter($value, Connection::PARAM_INT)));
        }
        $value = $queryBuilder->executeQuery()->fetchOne();
        return $value === false ? null : $value;
    }
}
