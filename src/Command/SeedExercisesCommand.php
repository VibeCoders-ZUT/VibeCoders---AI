<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(name: 'app:seed-exercises')]
class SeedExercisesCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        private readonly TranslatorInterface $translator,
        #[Autowire('%kernel.project_dir%/database/exercises.sql')]
        private readonly string $seedFile,
    ) {
        parent::__construct();
        $this->setDescription($this->translator->trans('console.seed_description'));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $sql = file_get_contents($this->seedFile);
        if ($sql === false) {
            $io->error($this->translator->trans('console.seed_unreadable'));

            return Command::FAILURE;
        }

        $added = $this->connection->executeStatement($sql);
        $io->success($this->translator->trans('console.seed_complete', ['%added%' => $added]));

        return Command::SUCCESS;
    }
}
