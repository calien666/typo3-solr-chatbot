<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\ChunkSource;

use Calien\SolrChatbot\ChunkSource\ChunkSourceInterface;
use Calien\SolrChatbot\ChunkSource\ChunkSourceRegistry;
use Calien\SolrChatbot\Domain\ChunkSourceContext;
use Calien\SolrChatbot\Exception\DuplicateChunkSourceException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ChunkSourceRegistryTest extends TestCase
{
    #[Test]
    public function sourceIsFoundByItsIdentifier(): void
    {
        $first = self::source('first');
        $second = self::source('second');

        $registry = new ChunkSourceRegistry([$first, $second]);

        $this->assertSame($second, $registry->get('second'));
        $this->assertSame(['first', 'second'], $registry->identifiers());
    }

    #[Test]
    public function unknownIdentifierFindsNoSource(): void
    {
        $registry = new ChunkSourceRegistry([self::source('first')]);

        $this->assertNull($registry->get('unknown'));
    }

    #[Test]
    public function identifierRegisteredTwiceIsRejected(): void
    {
        $this->expectException(DuplicateChunkSourceException::class);
        $this->expectExceptionCode(1796951153);

        new ChunkSourceRegistry([self::source('first'), self::source('first')]);
    }

    private static function source(string $identifier): ChunkSourceInterface
    {
        return new class ($identifier) implements ChunkSourceInterface {
            public function __construct(private readonly string $identifier) {}

            public function identifier(): string
            {
                return $this->identifier;
            }

            public function texts(ChunkSourceContext $context): array
            {
                return [];
            }
        };
    }
}
