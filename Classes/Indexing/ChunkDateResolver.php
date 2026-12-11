<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Indexing;

use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Exception\InvalidRecordChunkMappingException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * Reads the date of the content of a page or record that is being chunked, from its row in the default language: a
 * page's "last updated" date, else its last change of content; a record's `dateField` of its mapping.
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
            return $this->pageDate($context->uid);
        }
        $field = $context->mapping->dateField ?? '';
        if ($field === '') {
            return null;
        }
        $table = $context->mapping->table ?? $context->table;
        if (!$this->tcaSchemaFactory->has($table) || !$this->tcaSchemaFactory->get($table)->hasField($field)) {
            throw new InvalidRecordChunkMappingException(sprintf('The date field %s is no column of table %s.', $field, $table), 1797031682);
        }
        return $this->parser->parse($this->column($table, $field, $context->uid));
    }

    private function pageDate(int $uid): ?\DateTimeImmutable
    {
        return $this->parser->parse($this->column('pages', 'lastUpdated', $uid))
            ?? $this->parser->parse($this->column('pages', 'SYS_LASTCHANGED', $uid));
    }

    private function column(string $table, string $field, int $uid): mixed
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $value = $queryBuilder
            ->select($field)
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();
        return $value === false ? null : $value;
    }
}
