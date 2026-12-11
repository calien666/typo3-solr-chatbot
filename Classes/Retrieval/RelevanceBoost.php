<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Retrieval;

use Calien\SolrChatbot\Domain\RetrievalConfiguration;
use Calien\SolrChatbot\Domain\RetrievedChunk;

/**
 * The boost factor of a chunk: its type boost times its recency factor `(1 - w) + w / (1 + age / halfLife)`, the age
 * being the distance between now and the content date in days, in either direction. A chunk without a date gets
 * `1 - w`. Both the Solr function of the lexical query and the factor applied in the fusion come from here, so they
 * agree.
 */
final class RelevanceBoost
{
    /**
     * @return string An edismax `boost` function, empty when nothing is boosted
     */
    public function solrFunction(RetrievalConfiguration $configuration): string
    {
        $factors = [];
        foreach ($configuration->typeBoosts as $type => $boost) {
            $factors[] = sprintf("if(termfreq(type,'%s'),%s,1)", $type, $this->number($boost));
        }
        if ($configuration->recencyWeight > 0) {
            $factors[] = sprintf(
                'sum(%s,product(%s,if(exists(chunkDate_dateS),recip(div(abs(ms(NOW/HOUR,chunkDate_dateS)),86400000),1,%3$d,%3$d),0)))',
                $this->number(1 - $configuration->recencyWeight),
                $this->number($configuration->recencyWeight),
                $configuration->recencyHalfLife
            );
        }
        if (count($factors) < 2) {
            return $factors[0] ?? '';
        }
        return 'product(' . implode(',', $factors) . ')';
    }

    public function factor(RetrievedChunk $chunk, RetrievalConfiguration $configuration, \DateTimeImmutable $now): float
    {
        $factor = $configuration->typeBoosts[$chunk->type] ?? 1.0;
        $weight = $configuration->recencyWeight;
        if ($weight <= 0) {
            return $factor;
        }
        if ($chunk->date === null) {
            return $factor * (1 - $weight);
        }
        $age = abs($now->getTimestamp() - $chunk->date->getTimestamp()) / 86400;
        return $factor * ((1 - $weight) + $weight / (1 + $age / $configuration->recencyHalfLife));
    }

    private function number(float $value): string
    {
        return (string)round($value, 6);
    }
}
