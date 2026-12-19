<?php

namespace App\Command;

use App\Repository\AccessTokenRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(name: 'app:access-token:purge')]
class PurgeExpiredAccessTokensCommand extends Command
{
    public function __construct(
        private readonly AccessTokenRepository $tokens,
        private readonly TranslatorInterface $translator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setDescription($this->translator->trans('command.access_token_purge.description'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $count = $this->tokens->removeExpiredTokens();

        (new SymfonyStyle($input, $output))->success(
            $this->translator->trans('command.access_token_purge.done', ['%count%' => $count]),
        );

        return Command::SUCCESS;
    }
}
