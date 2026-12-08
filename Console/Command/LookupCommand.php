<?php

declare(strict_types=1);

namespace Vatlas\VatLookup\Console\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Vatlas\VatLookup\Api\LookupServiceInterface;
use Vatlas\VatLookup\Exception\ApiException;
use Vatlas\VatLookup\Exception\NotRegisteredException;
use Vatlas\VatLookup\Model\VatNumber;

/**
 * bin/magento vatlas:vat:lookup FR40303265045
 */
class LookupCommand extends Command
{
    private const ARGUMENT_VAT = 'vat-number';
    private const OPTION_COUNTRY = 'country';
    private const OPTION_STORE = 'store';

    /**
     * Constructor.
     *
     * @param LookupServiceInterface $lookupService
     * @param VatNumber $vatNumber
     */
    public function __construct(
        private readonly LookupServiceInterface $lookupService,
        private readonly VatNumber $vatNumber
    ) {
        parent::__construct();
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('vatlas:vat:lookup')
            ->setDescription('Look a VAT number up with vatlas and print the company.')
            ->addArgument(self::ARGUMENT_VAT, InputArgument::REQUIRED, 'VAT number, with or without its prefix')
            ->addOption(
                self::OPTION_COUNTRY,
                'c',
                InputOption::VALUE_REQUIRED,
                'Country code, if the number has no prefix'
            )
            ->addOption(self::OPTION_STORE, 's', InputOption::VALUE_REQUIRED, 'Store ID whose configuration to use');
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $store = $input->getOption(self::OPTION_STORE);
        $storeId = $store !== null ? (int) $store : null;

        if (!$this->lookupService->isAvailable($storeId)) {
            $output->writeln('<error>vatlas is disabled or has no API key. See Stores > Configuration > '
                . 'Customers > Vatlas VAT Lookup.</error>');

            return Command::FAILURE;
        }

        $number = $this->vatNumber->withPrefix(
            (string) $input->getOption(self::OPTION_COUNTRY),
            (string) $input->getArgument(self::ARGUMENT_VAT)
        );

        try {
            $company = $this->lookupService->lookup($number, $storeId);
        } catch (NotRegisteredException $e) {
            $output->writeln(sprintf('<comment>%s: not registered.</comment> %s', $number, $e->getMessage()));

            return Command::FAILURE;
        } catch (ApiException $e) {
            $output->writeln(sprintf('<error>%s: %s</error>', $e->getErrorCode(), $e->getMessage()));

            return Command::FAILURE;
        }

        foreach ($company->toArray() as $field => $value) {
            $output->writeln(sprintf('%-16s %s', $field, $value ?? '-'));
        }

        return $company->isActive() ? Command::SUCCESS : Command::FAILURE;
    }
}
