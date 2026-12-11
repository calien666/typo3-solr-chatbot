<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Domain;

use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Which content elements ContentElementReader reads: those whose `parentField` holds `parentUid` (`pid` for the
 * elements of a page), in `language`, visible to `userGroups`.
 */
final readonly class ContentElementQuery
{
    /**
     * @param list<int> $userGroups Frontend user groups of the visitor, [0, -1] for anonymous visitors
     * @param list<int> $colPos Columns of the elements outside containers, all when empty
     * @param array<string, list<string>> $typeFields Further fields to read by CType
     */
    public function __construct(
        public SiteLanguage $language,
        public array $userGroups,
        public string $parentField,
        public int $parentUid,
        public array $colPos = [],
        public array $typeFields = [],
    ) {}
}
