<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Command;

use Calien\SolrChatbot\Chat\ChatService;
use Calien\SolrChatbot\Chat\ChatSettingsFactory;
use Calien\SolrChatbot\Chat\PromptBuilder;
use Calien\SolrChatbot\Domain\ChatRequest;
use Calien\SolrChatbot\Domain\ScoredChunk;
use Calien\SolrChatbot\Exception\RetrievalFailedException;
use Calien\SolrChatbot\Retrieval\RetrievalService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

#[AsCommand(
    name: 'solr-chatbot:ask',
    description: 'Answers a question as an anonymous visitor of a site language, printing the answer and its sources; with -v, the retrieved chunks first.',
)]
final class AskCommand extends Command
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly ChatSettingsFactory $settingsFactory,
        private readonly ChatService $chatService,
        private readonly RetrievalService $retrieval,
        private readonly PromptBuilder $promptBuilder,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('site', InputArgument::REQUIRED, 'Identifier of the site');
        $this->addArgument('language', InputArgument::REQUIRED, 'Language id of the site');
        $this->addArgument('question', InputArgument::REQUIRED, 'The question');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $site = $this->siteFinder->getSiteByIdentifier((string)$input->getArgument('site'));
        $scope = $this->settingsFactory->scope($site, (int)$input->getArgument('language'), [0, -1]);
        if ($scope === null) {
            $output->writeln(sprintf('<error>Language %d of site %s has no Solr core.</error>', (int)$input->getArgument('language'), $site->getIdentifier()));
            return Command::FAILURE;
        }
        $request = new ChatRequest((string)$input->getArgument('question'), [], $scope);
        $settings = $this->settingsFactory->forSite($site, $site->getLanguageById((int)$input->getArgument('language')));
        if ($output->isVerbose()) {
            try {
                $this->printChunks($this->retrieval->retrieve($request->question, $scope, $settings->retrieval), $settings->chat->timezone, $output);
            } catch (RetrievalFailedException $exception) {
                $output->writeln(sprintf('<error>The retrieval failed: %s</error>', $exception->getMessage()));
            }
        }
        $result = Command::SUCCESS;
        foreach ($this->chatService->answer($request, $settings) as $line) {
            $event = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $result = $this->print(is_array($event) ? $event : [], $output) ? $result : Command::FAILURE;
        }
        return $result;
    }

    /**
     * @param list<ScoredChunk> $chunks
     * @param string $timezone The time zone of the dates, empty for the PHP default time zone
     */
    private function printChunks(array $chunks, string $timezone, OutputInterface $output): void
    {
        $timezone = new \DateTimeZone($timezone !== '' ? $timezone : date_default_timezone_get());
        $table = new Table($output);
        $table->setHeaders(['Rank', 'Lexical', 'Vector', 'Score', 'Date', 'Title', 'URL']);
        foreach ($chunks as $index => $scored) {
            $table->addRow([
                $index + 1,
                $scored->ranks[RetrievalService::LEXICAL] ?? '-',
                $scored->ranks[RetrievalService::VECTOR] ?? '-',
                sprintf('%.4F', $scored->score),
                $scored->chunk->date?->setTimezone($timezone)->format('Y-m-d') ?? '-',
                $this->promptBuilder->title($scored),
                $scored->chunk->url,
            ]);
        }
        $table->render();
        $output->writeln('');
    }

    /**
     * @param array<mixed> $event A decoded event of the answer stream
     * @return bool false for an error event
     */
    private function print(array $event, OutputInterface $output): bool
    {
        $type = $event['type'] ?? '';
        if ($type === 'token') {
            $output->write((string)($event['text'] ?? ''));
        }
        if ($type === 'sources') {
            $output->writeln(['', '', 'Sources:']);
            foreach (is_array($event['sources'] ?? null) ? $event['sources'] : [] as $source) {
                $output->writeln(sprintf('[%d] %s: %s', $source['id'] ?? 0, $source['title'] ?? '', $source['url'] ?? ''));
            }
        }
        if ($type === 'notice') {
            $output->writeln(['', (string)($event['text'] ?? '')]);
        }
        if ($type === 'error') {
            $output->writeln(['', sprintf('<error>The answer failed: %s</error>', (string)($event['code'] ?? ''))]);
            return false;
        }
        return true;
    }
}
