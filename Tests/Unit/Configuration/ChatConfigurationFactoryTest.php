<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Tests\Unit\Configuration;

use Calien\SolrChatbot\Configuration\ChatConfigurationFactory;
use Calien\SolrChatbot\Domain\AddressForm;
use Calien\SolrChatbot\Exception\InvalidSiteSettingException;
use Calien\SolrChatbot\Exception\MissingSiteSettingException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;

final class ChatConfigurationFactoryTest extends TestCase
{
    #[Test]
    public function configurationCarriesTheChatSettingsOfTheSite(): void
    {
        $settings = SiteSettings::createFromSettingsTree(self::settings());

        $configuration = (new ChatConfigurationFactory())->fromSiteSettings($settings);

        $this->assertSame('qwen3', $configuration->model);
        $this->assertSame('You answer questions about our products.', $configuration->systemPrompt);
        $this->assertSame('', $configuration->noAnswerText);
        $this->assertSame('LLL:EXT:solr_chatbot/Resources/Private/Language/chat.xlf:notice', $configuration->noticeText);
        $this->assertSame(500, $configuration->maximumQuestionLength);
        $this->assertSame(6, $configuration->maximumHistoryTurns);
        $this->assertSame(60, $configuration->timeout);
        $this->assertSame(10, $configuration->rateLimit);
        $this->assertSame(60, $configuration->rateLimitInterval);
        $this->assertSame(4, $configuration->maximumConcurrentAnswers);
        $this->assertSame(120, $configuration->maximumAnswerTime);
    }

    #[Test]
    public function modelOptionsAndTimeZoneAreRead(): void
    {
        $settings = SiteSettings::createFromSettingsTree(self::settings(chat: [
            'temperature' => ' 0.2 ',
            'contextLength' => 8192,
            'timezone' => ' Europe/Berlin ',
        ]));

        $configuration = (new ChatConfigurationFactory())->fromSiteSettings($settings);

        $this->assertSame(0.2, $configuration->temperature);
        $this->assertSame(8192, $configuration->contextLength);
        $this->assertSame('Europe/Berlin', $configuration->timezone);
    }

    #[Test]
    public function withoutModelOptionsTheModelDefaultsApply(): void
    {
        $settings = SiteSettings::createFromSettingsTree(self::settings(chat: [
            'temperature' => '',
            'contextLength' => 0,
            'timezone' => '',
        ]));

        $configuration = (new ChatConfigurationFactory())->fromSiteSettings($settings);

        $this->assertNull($configuration->temperature);
        $this->assertSame(0, $configuration->contextLength);
        $this->assertSame('', $configuration->timezone);
    }

    #[Test]
    public function zeroConcurrentAnswersIsAccepted(): void
    {
        $settings = SiteSettings::createFromSettingsTree(self::settings(maximumConcurrentAnswers: 0));

        $this->assertSame(0, (new ChatConfigurationFactory())->fromSiteSettings($settings)->maximumConcurrentAnswers);
    }

    #[Test]
    public function missingAddressFormIsFormal(): void
    {
        $settings = SiteSettings::createFromSettingsTree(self::settings());

        $this->assertSame(AddressForm::Formal, (new ChatConfigurationFactory())->fromSiteSettings($settings)->addressForm);
    }

    #[Test]
    #[DataProvider('addressForms')]
    public function addressFormIsReadFromTheSite(string $value, AddressForm $expected): void
    {
        $tree = self::settings();
        $tree['solrChatbot']['addressForm'] = $value;

        $configuration = (new ChatConfigurationFactory())->fromSiteSettings(SiteSettings::createFromSettingsTree($tree));

        $this->assertSame($expected, $configuration->addressForm);
    }

    public static function addressForms(): \Generator
    {
        yield 'formal' => [
            'value' => 'formal',
            'expected' => AddressForm::Formal,
        ];
        yield 'informal' => [
            'value' => 'informal',
            'expected' => AddressForm::Informal,
        ];
    }

    #[Test]
    public function unknownAddressFormIsRejected(): void
    {
        $tree = self::settings();
        $tree['solrChatbot']['addressForm'] = 'casual';

        $this->expectException(InvalidSiteSettingException::class);
        $this->expectExceptionCode(1797015756);

        (new ChatConfigurationFactory())->fromSiteSettings(SiteSettings::createFromSettingsTree($tree));
    }

    #[Test]
    public function missingModelIsRejected(): void
    {
        $tree = self::settings();
        $tree['solrChatbot']['chat']['model'] = ' ';

        $this->expectException(MissingSiteSettingException::class);
        $this->expectExceptionCode(1796944502);

        (new ChatConfigurationFactory())->fromSiteSettings(SiteSettings::createFromSettingsTree($tree));
    }

    #[Test]
    public function missingNumberIsRejected(): void
    {
        $tree = self::settings();
        unset($tree['solrChatbot']['rateLimit']['requests']);

        $this->expectException(MissingSiteSettingException::class);
        $this->expectExceptionCode(1796944503);

        (new ChatConfigurationFactory())->fromSiteSettings(SiteSettings::createFromSettingsTree($tree));
    }

    /**
     * @param array<string, mixed> $tree
     */
    #[Test]
    #[DataProvider('inconsistentSettingsDataProvider')]
    public function inconsistentSettingsAreRejected(array $tree, int $expectedCode): void
    {
        $this->expectException(InvalidSiteSettingException::class);
        $this->expectExceptionCode($expectedCode);

        (new ChatConfigurationFactory())->fromSiteSettings(SiteSettings::createFromSettingsTree($tree));
    }

    public static function inconsistentSettingsDataProvider(): \Generator
    {
        yield 'question length zero' => [
            'tree' => self::settings(maximumQuestionLength: 0),
            'expectedCode' => 1796944504,
        ];
        yield 'negative history turns' => [
            'tree' => self::settings(maximumHistoryTurns: -1),
            'expectedCode' => 1796944504,
        ];
        yield 'timeout zero' => [
            'tree' => self::settings(timeout: 0),
            'expectedCode' => 1796944505,
        ];
        yield 'no request allowed' => [
            'tree' => self::settings(rateLimit: 0),
            'expectedCode' => 1796944506,
        ];
        yield 'interval zero' => [
            'tree' => self::settings(rateLimitInterval: 0),
            'expectedCode' => 1796944506,
        ];
        yield 'negative concurrent answers' => [
            'tree' => self::settings(maximumConcurrentAnswers: -1),
            'expectedCode' => 1796979375,
        ];
        yield 'answer time zero' => [
            'tree' => self::settings(maximumAnswerTime: 0),
            'expectedCode' => 1796979375,
        ];
        yield 'temperature that is no number' => [
            'tree' => self::settings(chat: ['temperature' => 'warm']),
            'expectedCode' => 1797031679,
        ];
        yield 'negative temperature' => [
            'tree' => self::settings(chat: ['temperature' => '-0.5']),
            'expectedCode' => 1797031679,
        ];
        yield 'negative context length' => [
            'tree' => self::settings(chat: ['contextLength' => -1]),
            'expectedCode' => 1797031680,
        ];
        yield 'unknown time zone' => [
            'tree' => self::settings(chat: ['timezone' => 'Europe/Worms']),
            'expectedCode' => 1797031681,
        ];
    }

    /**
     * @param array<string, mixed> $chat Further chat settings
     * @return array<string, mixed>
     */
    private static function settings(
        int $maximumQuestionLength = 500,
        int $maximumHistoryTurns = 6,
        int $timeout = 60,
        int $rateLimit = 10,
        int $rateLimitInterval = 60,
        int $maximumConcurrentAnswers = 4,
        int $maximumAnswerTime = 120,
        array $chat = [],
    ): array {
        return [
            'solrChatbot' => [
                'chat' => [
                    'model' => 'qwen3',
                    'systemPrompt' => 'You answer questions about our products.',
                    'noAnswerText' => '',
                    'noticeText' => 'LLL:EXT:solr_chatbot/Resources/Private/Language/chat.xlf:notice',
                    'maximumQuestionLength' => $maximumQuestionLength,
                    'maximumHistoryTurns' => $maximumHistoryTurns,
                    'timeout' => $timeout,
                    ...$chat,
                ],
                'rateLimit' => [
                    'requests' => $rateLimit,
                    'interval' => $rateLimitInterval,
                ],
                'concurrency' => [
                    'maximumAnswers' => $maximumConcurrentAnswers,
                    'maximumAnswerTime' => $maximumAnswerTime,
                ],
            ],
        ];
    }
}
