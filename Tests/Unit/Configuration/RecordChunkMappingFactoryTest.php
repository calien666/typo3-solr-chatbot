<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Configuration;

use Calien\SolrChatbot\Configuration\RecordChunkMappingFactory;
use Calien\SolrChatbot\Domain\RecordChunkMapping;
use Calien\SolrChatbot\Exception\InvalidRecordChunkMappingException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RecordChunkMappingFactoryTest extends TestCase
{
    #[Test]
    public function chatbotBlockOfTheIndexQueueConfigurationBecomesTheMapping(): void
    {
        $configuration = [
            'type' => 'tx_news_domain_model_news',
            'chatbot.' => [
                'source' => 'recordFields',
                'fields' => 'title, teaser ,bodytext',
                'contentElementRelation' => 'content_elements',
                'metadata' => 'datetime_dateS, category_stringM',
            ],
        ];

        $mapping = (new RecordChunkMappingFactory())->fromIndexQueueConfiguration($configuration, 'news');

        $this->assertEquals(new RecordChunkMapping(
            source: 'recordFields',
            table: 'tx_news_domain_model_news',
            fields: ['title', 'teaser', 'bodytext'],
            contentElementRelation: 'content_elements',
            metadata: ['datetime_dateS', 'category_stringM'],
        ), $mapping);
    }

    #[Test]
    public function configurationNameIsTheTableWithoutType(): void
    {
        $configuration = [
            'chatbot.' => [
                'source' => 'myRecords',
            ],
        ];

        $mapping = (new RecordChunkMappingFactory())->fromIndexQueueConfiguration($configuration, 'tx_product');

        $this->assertEquals(new RecordChunkMapping(source: 'myRecords', table: 'tx_product'), $mapping);
    }

    #[Test]
    public function dateFieldOfTheChatbotBlockIsRead(): void
    {
        $configuration = [
            'type' => 'tx_news_domain_model_news',
            'chatbot.' => [
                'source' => 'recordFields',
                'dateField' => ' datetime ',
            ],
        ];

        $mapping = (new RecordChunkMappingFactory())->fromIndexQueueConfiguration($configuration, 'news');

        $this->assertSame('datetime', $mapping?->dateField);
    }

    #[Test]
    public function dateFieldThatIsNoColumnNameIsRejected(): void
    {
        $configuration = [
            'chatbot.' => [
                'source' => 'recordFields',
                'dateField' => 'datetime, crdate',
            ],
        ];

        $this->expectException(InvalidRecordChunkMappingException::class);
        $this->expectExceptionCode(1797031641);

        (new RecordChunkMappingFactory())->fromIndexQueueConfiguration($configuration, 'news');
    }

    #[Test]
    public function indexQueueConfigurationWithoutChatbotBlockHasNoMapping(): void
    {
        $configuration = [
            'type' => 'tx_news_domain_model_news',
        ];

        $this->assertNull((new RecordChunkMappingFactory())->fromIndexQueueConfiguration($configuration, 'news'));
    }

    #[Test]
    public function chatbotBlockWithoutSourceIsRejected(): void
    {
        $configuration = [
            'chatbot.' => [
                'fields' => 'title',
            ],
        ];

        $this->expectException(InvalidRecordChunkMappingException::class);
        $this->expectExceptionCode(1796951720);

        (new RecordChunkMappingFactory())->fromIndexQueueConfiguration($configuration, 'news');
    }
}
