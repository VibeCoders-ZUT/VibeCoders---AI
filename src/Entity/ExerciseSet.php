<?php

namespace App\Entity;

use App\Repository\ExerciseSetRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ExerciseSetRepository::class)]
class ExerciseSet
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    #[Assert\NotNull(message: 'workout.error.reps_required')]
    #[Assert\PositiveOrZero(message: 'workout.error.reps_negative')]
    private ?int $repetitions = null;

    #[ORM\Column]
    #[Assert\NotNull(message: 'workout.error.weight_required')]
    #[Assert\PositiveOrZero(message: 'workout.error.weight_negative')]
    private ?float $weight = null;

    #[ORM\Column]
    #[Assert\NotNull]
    #[Assert\Positive]
    private ?int $setNumber = null;

    #[ORM\ManyToOne(inversedBy: 'exerciseSets')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?WorkoutExercise $workoutExercise = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRepetitions(): ?int
    {
        return $this->repetitions;
    }

    public function setRepetitions(int $repetitions): static
    {
        $this->repetitions = $repetitions;

        return $this;
    }

    public function getWeight(): ?float
    {
        return $this->weight;
    }

    public function setWeight(float $weight): static
    {
        $this->weight = $weight;

        return $this;
    }

    public function getSetNumber(): ?int
    {
        return $this->setNumber;
    }

    public function setSetNumber(int $setNumber): static
    {
        $this->setNumber = $setNumber;

        return $this;
    }

    public function getWorkoutExercise(): ?WorkoutExercise
    {
        return $this->workoutExercise;
    }

    public function setWorkoutExercise(?WorkoutExercise $workoutExercise): static
    {
        $this->workoutExercise = $workoutExercise;

        return $this;
    }

    public function getVolume(): float
    {
        return (float) ($this->repetitions ?? 0) * ($this->weight ?? 0.0);
    }
}
