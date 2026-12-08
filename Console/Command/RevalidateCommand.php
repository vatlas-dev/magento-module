<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Console\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Vatlas\VatLookup\Model\Config;
use Vatlas\VatLookup\Model\Revalidator;
use Vatlas\VatLookup\Model\VatNumberRegistry;

/**
 * bin/magento vatlas:vat:revalidate [--all] [--limit=N]
 */
class RevalidateCommand extends Command
{
    private const OPTION_ALL = 'all';
    private const OPTION_LIMIT = 'limit';

    /**
     * Constructor.
     *
     * @param Revalidator $revalidator
     * @param VatNumberRegistry $registry
     * @param Config $config
     */
    public function __construct(
        private readonly Revalidator $revalidator,
        private readonly VatNumberRegistry $registry,
        private readonly Config $config
    ) {
        parent::__construct();
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('vatlas:vat:revalidate')
            ->setDescription('Check tracked VAT numbers again: the ones that are due, or all of them.')
            ->addOption(
                self::OPTION_ALL,
                'a',
                InputOption::VALUE_NONE,
                'Check every tracked number, not only the due ones'
            )
            ->addOption(self::OPTION_LIMIT, 'l', InputOption::VALUE_REQUIRED, 'Check at most this many numbers', '100');
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption(self::OPTION_ALL)) {
            $this->registry->markAllDue();
        }
        $limit = max(1, (int) $input->getOption(self::OPTION_LIMIT));

        $result = $this->revalidator->runDue($limit);

        $due = $this->registry->countDue();
        $output->writeln(sprintf(
            '%d checked: %d valid, %d invalid, %d unconfirmed, %d failed. %d still due.',
            $result->checked(),
            $result->valid,
            $result->invalid,
            $result->unknown,
            $result->failed,
            $due
        ));
        if ($due > 0 && !$this->config->isAutoRevalidationEnabled()) {
            $output->writeln('<comment>Background checks are off: run this command again for the next ones.</comment>');
        }
        if ($result->stoppedBy !== null) {
            $output->writeln('<error>Stopped: ' . $result->stoppedBy . '</error>');

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
