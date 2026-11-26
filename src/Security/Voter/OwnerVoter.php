<?php

namespace App\Security\Voter;

use App\Entity\Category;
use App\Entity\Exercise;
use App\Entity\ExerciseSet;
use App\Entity\Goal;
use App\Entity\Measurement;
use App\Entity\Observation;
use App\Entity\User;
use App\Entity\Workout;
use App\Entity\WorkoutExercise;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class OwnerVoter extends Voter
{
    public const VIEW = 'RECORD_VIEW';
    public const EDIT = 'RECORD_EDIT';
    public const DELETE = 'RECORD_DELETE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!in_array($attribute, [self::VIEW, self::EDIT, self::DELETE], true)) {
            return false;
        }

        return $subject instanceof Workout
            || $subject instanceof Exercise
            || $subject instanceof WorkoutExercise
            || $subject instanceof ExerciseSet
            || $subject instanceof Measurement
            || $subject instanceof Category
            || $subject instanceof Observation
            || $subject instanceof Goal;
    }

    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token,
        ?Vote $vote = null
    ): bool {
        $user = $token->getUser();

        if (!$user instanceof User || $user->getId() === null) {
            return false;
        }

        if ($subject instanceof Exercise && $subject->getUser() === null) {
            return $attribute === self::VIEW;
        }

        $owner = match (true) {
            $subject instanceof Workout,
            $subject instanceof Exercise,
            $subject instanceof Measurement,
            $subject instanceof Category => $subject->getUser(),

            $subject instanceof WorkoutExercise =>
                $subject->getWorkout()?->getUser(),

            $subject instanceof ExerciseSet =>
                $subject->getWorkoutExercise()?->getWorkout()?->getUser(),

            $subject instanceof Observation,
            $subject instanceof Goal =>
                $subject->getCategory()?->getUser(),

            default => null,
        };

        return $owner !== null
            && $owner->getId() === $user->getId();
    }
}
