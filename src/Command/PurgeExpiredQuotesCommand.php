<?php

namespace App\Command;

use App\Repository\QuoteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(name: 'app:quote:purge')]
class PurgeExpiredQuotesCommand extends Command
{
    public const DEFAULT_BATCH_SIZE = 100;
    public const MAX_BATCH_SIZE = 1000;

    public function __construct(
        private readonly QuoteRepository $quotes,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription($this->translator->trans('command.quote_purge.description'))
            ->addOption('dry-run', null, InputOption::VALUE_NONE, $this->translator->trans('command.quote_purge.option_dry_run'))
            ->addOption('batch-size', null, InputOption::VALUE_REQUIRED, $this->translator->trans('command.quote_purge.option_batch_size', ['%max%' => self::MAX_BATCH_SIZE]), (string) self::DEFAULT_BATCH_SIZE);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $rawBatchSize = (string) $input->getOption('batch-size');

        if (preg_match('/^[1-9][0-9]{0,3}$/', $rawBatchSize) !== 1 || (int) $rawBatchSize > self::MAX_BATCH_SIZE) {
            $io->error($this->translator->trans('command.quote_purge.invalid_batch_size', ['%max%' => self::MAX_BATCH_SIZE]));

            return Command::INVALID;
        }

        $batchSize = (int) $rawBatchSize;
        $now = \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('UTC'));

        if ($input->getOption('dry-run')) {
            $io->success($this->translator->trans('command.quote_purge.dry_run_done', ['%count%' => $this->quotes->countPurgeable($now)]));

            return Command::SUCCESS;
        }

        $deleted = 0;
        $batches = 0;
        $previous = null;

        while (($ids = $this->quotes->findPurgeableIds($now, $batchSize)) !== [] && $ids !== $previous) {
            try {
                $deleted += $this->em->wrapInTransaction(fn (): int => $this->quotes->deleteExpiredByIds($ids, $now));
            } catch (\Throwable $exception) {
                $this->logger->error('Quote purge batch failed', ['class' => $exception::class, 'deleted' => $deleted, 'batches' => $batches]);
                $io->error($this->translator->trans('command.quote_purge.failed', ['%count%' => $deleted, '%batches%' => $batches]));

                return Command::FAILURE;
            }

            ++$batches;
            $previous = $ids;
        }

        $io->success($this->translator->trans('command.quote_purge.done', ['%count%' => $deleted, '%batches%' => $batches]));

        return Command::SUCCESS;
    }
}
