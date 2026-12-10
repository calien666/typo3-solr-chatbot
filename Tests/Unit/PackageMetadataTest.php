<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Proves that composer.json carries the metadata TYPO3 classic mode reads instead of ext_emconf.php.
 */
final class PackageMetadataTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';

    #[Test]
    public function descriptionStartsWithTheExtensionTitle(): void
    {
        $this->assertStringStartsWith('Solr Chatbot - ', $this->readComposerJson()->description);
    }

    #[Test]
    public function extensionKeyAndVersionAreDeclared(): void
    {
        $typo3 = $this->readComposerJson()->extra->{'typo3/cms'};

        $this->assertSame('solr_chatbot', $typo3->{'extension-key'});
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+(-(dev|alpha\d*|beta\d*|RC\d*))?$/', $typo3->version);
    }

    #[Test]
    public function providesPackagesIsAnObject(): void
    {
        $this->assertInstanceOf(\stdClass::class, $this->readComposerJson()->extra->{'typo3/cms'}->Package->providesPackages);
    }

    #[Test]
    public function noExtEmconfIsShipped(): void
    {
        $this->assertFileDoesNotExist(self::ROOT . 'ext_emconf.php');
    }

    private function readComposerJson(): \stdClass
    {
        $composer = json_decode((string)file_get_contents(self::ROOT . 'composer.json'), false, 512, JSON_THROW_ON_ERROR);
        $this->assertInstanceOf(\stdClass::class, $composer);
        return $composer;
    }
}
