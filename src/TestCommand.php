<?php

declare(strict_types=1);

namespace Esanweb\Sentinel;

use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'sentinel:test', description: 'Create a real test issue and trigger matching Sentinel notifications.')]
final class TestCommand extends Command
{
    public function __construct(private readonly Client $client)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $output->writeln($this->client->sendTestAlert(), OutputInterface::OUTPUT_RAW);

            return self::SUCCESS;
        } catch (RuntimeException $error) {
            $output->writeln($error->getMessage(), OutputInterface::OUTPUT_RAW);

            return self::FAILURE;
        }
    }
}
