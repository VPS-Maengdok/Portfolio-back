<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(name: 'app:messenger:purge-failed')]
class PurgeFailedMessagesCommand extends Command
{
    public const DEFAULT_DAYS = 30;
    public const MAX_DAYS = 3650;
    public const FAILED_QUEUE = 'failed';

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription($this->translator->trans('command.messenger_purge_failed.description'))
            ->addOption('dry-run', null, InputOption::VALUE_NONE, $this->translator->trans('command.messenger_purge_failed.option_dry_run'))
            ->addOption('days', null, InputOption::VALUE_REQUIRED, $this->translator->trans('command.messenger_purge_failed.option_days', ['%max%' => self::MAX_DAYS]), (string) self::DEFAULT_DAYS);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $rawDays = (string) $input->getOption('days');

        if (preg_match('/^[1-9][0-9]{0,3}$/', $rawDays) !== 1 || (int) $rawDays > self::MAX_DAYS) {
            $io->error($this->translator->trans('command.messenger_purge_failed.invalid_days', ['%max%' => self::MAX_DAYS]));

            return Command::INVALID;
        }

        $cutoff = \DateTimeImmutable::createFromInterface($this->clock->now())
            ->setTimezone(new \DateTimeZone('UTC'))
            ->modify(sprintf('-%d days', (int) $rawDays))
            ->format('Y-m-d H:i:s');
        $parameters = ['queue' => self::FAILED_QUEUE, 'cutoff' => $cutoff];

        try {
            if ($input->getOption('dry-run')) {
                $count = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE queue_name = :queue AND created_at < :cutoff', $parameters);
                $io->success($this->translator->trans('command.messenger_purge_failed.dry_run_done', ['%count%' => $count, '%days%' => (int) $rawDays]));

                return Command::SUCCESS;
            }

            $count = (int) $this->connection->executeStatement('DELETE FROM messenger_messages WHERE queue_name = :queue AND created_at < :cutoff', $parameters);
        } catch (\Throwable $exception) {
            $this->logger->error('Failed messages purge failed', ['class' => $exception::class]);
            $io->error($this->translator->trans('command.messenger_purge_failed.failed'));

            return Command::FAILURE;
        }

        $io->success($this->translator->trans('command.messenger_purge_failed.done', ['%count%' => $count, '%days%' => (int) $rawDays]));

        return Command::SUCCESS;
    }
}
