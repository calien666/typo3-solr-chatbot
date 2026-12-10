<?php

declare(strict_types=1);

namespace Calien\SolrChatbot\Command;

use Calien\SolrChatbot\Configuration\ChatbotConfigurationFactory;
use Calien\SolrChatbot\Exception\CoreWithoutModelException;
use Calien\SolrChatbot\Exception\ModelStoreNotAvailableException;
use Calien\SolrChatbot\Exception\ModelUploadFailedException;
use Calien\SolrChatbot\Exception\SolrCoreNotReachableException;
use Calien\SolrChatbot\Solr\ModelDefinitionFactory;
use Calien\SolrChatbot\Solr\ModelStoreClient;
use Calien\SolrChatbot\Solr\SolrCoreResolver;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Site\SiteFinder;

#[AsCommand(
    name: 'solr-chatbot:model:upload',
    description: 'Uploads the Ollama embedding model to the Solr cores of a site, replacing an existing one.',
)]
final class UploadModelCommand extends Command
{
    public function __construct(
        private readonly SiteFinder $siteFinder,
        private readonly ChatbotConfigurationFactory $configurationFactory,
        private readonly ModelDefinitionFactory $modelDefinitionFactory,
        private readonly SolrCoreResolver $solrCoreResolver,
        private readonly ModelStoreClient $modelStoreClient,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('site', InputArgument::REQUIRED, 'Identifier of the site');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $site = $this->siteFinder->getSiteByIdentifier((string)$input->getArgument('site'));
        $definition = $this->modelDefinitionFactory->fromConfiguration(
            $this->configurationFactory->fromSiteSettings($site->getSettings())
        );
        $failed = false;
        $replaced = false;
        foreach ($this->solrCoreResolver->forSite($site) as $core) {
            try {
                $replaced = $this->modelStoreClient->replaceModel($core, $definition) || $replaced;
                $io->writeln(sprintf('Uploaded the model %s to Solr core %s.', $definition->modelName, $core->name));
            } catch (CoreWithoutModelException|ModelStoreNotAvailableException|ModelUploadFailedException|SolrCoreNotReachableException $exception) {
                $failed = true;
                $io->error($exception->getMessage());
            }
        }
        if ($replaced) {
            $io->warning('An existing model was replaced. Run a full reindex of the site, so all chunks get new vectors.');
        }
        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
