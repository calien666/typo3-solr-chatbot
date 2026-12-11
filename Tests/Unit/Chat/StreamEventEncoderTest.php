<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Chat;

use Calien\SolrChatbot\Chat\StreamEventEncoder;
use Calien\SolrChatbot\Domain\Source;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StreamEventEncoderTest extends TestCase
{
    #[Test]
    public function statusCarriesItsCode(): void
    {
        $this->assertSame("{\"type\":\"status\",\"code\":\"searching\"}\n", (new StreamEventEncoder())->status('searching'));
    }

    #[Test]
    public function tokenIsOneJsonLine(): void
    {
        $this->assertSame("{\"type\":\"token\",\"text\":\"Drei Monate\\n<b>[1]</b>\"}\n", (new StreamEventEncoder())->token("Drei Monate\n<b>[1]</b>"));
    }

    #[Test]
    public function nonAsciiTextAndSlashesStayReadable(): void
    {
        $this->assertSame("{\"type\":\"token\",\"text\":\"Kündigung/Frist\"}\n", (new StreamEventEncoder())->token('Kündigung/Frist'));
    }

    #[Test]
    public function invalidUtf8IsReplacedInsteadOfBreakingTheStream(): void
    {
        $line = (new StreamEventEncoder())->token("a\xC3");

        $this->assertSame(['type' => 'token', 'text' => "a\u{FFFD}"], json_decode($line, true));
    }

    #[Test]
    public function noticeIsOneJsonLine(): void
    {
        $this->assertSame("{\"type\":\"notice\",\"text\":\"The linked pages are binding.\"}\n", (new StreamEventEncoder())->notice('The linked pages are binding.'));
    }

    #[Test]
    public function sourcesListIdTitleAndUrl(): void
    {
        $line = (new StreamEventEncoder())->sources([
            new Source(1, 'Contracts - Notice period', 'https://example.com/contracts#c11'),
            new Source(2, 'Fees', 'https://example.com/fees#c20'),
        ]);

        $this->assertSame(
            '{"type":"sources","sources":[{"id":1,"title":"Contracts - Notice period","url":"https://example.com/contracts#c11"},'
            . '{"id":2,"title":"Fees","url":"https://example.com/fees#c20"}]}' . "\n",
            $line
        );
    }

    #[Test]
    public function emptySourcesAreAnEmptyList(): void
    {
        $this->assertSame("{\"type\":\"sources\",\"sources\":[]}\n", (new StreamEventEncoder())->sources([]));
    }

    #[Test]
    public function errorCarriesItsCode(): void
    {
        $this->assertSame("{\"type\":\"error\",\"code\":\"chat_model_failed\"}\n", (new StreamEventEncoder())->error('chat_model_failed'));
    }

    #[Test]
    public function doneHasNoPayload(): void
    {
        $this->assertSame("{\"type\":\"done\"}\n", (new StreamEventEncoder())->done());
    }
}
