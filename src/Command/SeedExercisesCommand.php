<?php

namespace App\Command;

use App\Data\ExerciseCatalog;
use App\Entity\Exercise;
use App\Repository\ExerciseRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:seed-exercises',
    description: 'Uzupełnia domyślny katalog ćwiczeń.'
)]
class SeedExercisesCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ExerciseRepository $exerciseRepository
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $io = new SymfonyStyle($input, $output);

        $added = 0;
        $skipped = 0;

        foreach (ExerciseCatalog::EXERCISES as $muscleGroup => $names) {
            foreach ($names as $name) {
                $existing = $this->exerciseRepository->findOneBy([
                    'name' => $name,
                    'user' => null,
                ]);

                if ($existing !== null) {
                    $skipped++;

                    continue;
                }

                $exercise = new Exercise();
                $exercise->setName($name);
                $exercise->setMuscleGroup($muscleGroup);
                $exercise->setUser(null);

                $this->entityManager->persist($exercise);

                $added++;
            }
        }

        $this->entityManager->flush();

        $io->success(sprintf(
            'Dodano: %d. Pominięto istniejące: %d.',
            $added,
            $skipped
        ));

        return Command::SUCCESS;
    }
}
