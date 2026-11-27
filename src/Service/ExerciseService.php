<?php

namespace App\Service;

use App\Entity\Exercise;
use App\Entity\User;
use App\Repository\ExerciseRepository;
use Collator;
use Doctrine\ORM\EntityManagerInterface;

class ExerciseService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ExerciseRepository $exerciseRepository
    ) {
    }

    public function getAvailableExercises(
        User $user,
        string $search = '',
        ?string $muscleGroup = null
    ): array {
        if ($user->getId() === null) {
            throw new \InvalidArgumentException(
                'Użytkownik nie istnieje.'
            );
        }

        $defaultExercises = $this->exerciseRepository->findBy([
            'user' => null,
        ]);

        $privateExercises = $this->exerciseRepository->findBy([
            'user' => $user,
        ]);

        $exercises = array_merge(
            $defaultExercises,
            $privateExercises
        );

        $search = mb_strtolower(trim($search));

        $exercises = array_filter(
            $exercises,
            function (Exercise $exercise) use (
                $search,
                $muscleGroup
            ): bool {
                if (
                    $muscleGroup !== null
                    && $exercise->getMuscleGroup() !== $muscleGroup
                ) {
                    return false;
                }

                if ($search === '') {
                    return true;
                }

                return mb_stripos(
                    $exercise->getName(),
                    $search
                ) !== false;
            }
        );

        $collator = new Collator('pl_PL');

        usort(
            $exercises,
            static fn (Exercise $a, Exercise $b): int =>
                $collator->compare(
                    $a->getName(),
                    $b->getName()
                )
        );

        return array_values($exercises);
    }

    public function createCustomExercise(
        User $user,
        string $name,
        ?string $muscleGroup = null
    ): Exercise {
        if ($user->getId() === null) {
            throw new \InvalidArgumentException(
                'Użytkownik nie istnieje.'
            );
        }

        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 255) {
            throw new \InvalidArgumentException(
                'Nazwa ćwiczenia musi mieć od 1 do 255 znaków.'
            );
        }

        if ($muscleGroup !== null) {
            $muscleGroup = trim($muscleGroup);

            if ($muscleGroup === '') {
                $muscleGroup = null;
            } elseif (mb_strlen($muscleGroup) > 100) {
                throw new \InvalidArgumentException(
                    'Nazwa grupy mięśniowej jest za długa.'
                );
            }
        }

        $availableExercises = $this->getAvailableExercises($user);

        foreach ($availableExercises as $existingExercise) {
            if (
                mb_strtolower($existingExercise->getName())
                === mb_strtolower($name)
            ) {
                throw new \InvalidArgumentException(
                    'Ćwiczenie o tej nazwie już istnieje.'
                );
            }
        }

        $exercise = new Exercise();
        $exercise->setName($name);
        $exercise->setMuscleGroup($muscleGroup);
        $exercise->setUser($user);

        $this->entityManager->persist($exercise);
        $this->entityManager->flush();

        return $exercise;
    }
}
