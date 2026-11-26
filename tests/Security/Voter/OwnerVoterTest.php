<?php

namespace App\Tests\Security\Voter;

use App\Entity\Exercise;
use App\Entity\User;
use App\Entity\Workout;
use App\Security\Voter\OwnerVoter;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class OwnerVoterTest extends TestCase
{
    private function createUser(int $id, array $roles = []): User
    {
        $user = new User();
        $user->setRoles($roles);

        $property = new ReflectionProperty(User::class, 'id');
        $property->setValue($user, $id);

        return $user;
    }

    private function createToken(User $user): TokenInterface
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn($user);

        return $token;
    }

    public function testOwnerHasAccess(): void
    {
        $user = $this->createUser(1);
        $workout = new Workout();
        $workout->setUser($user);

        $voter = new OwnerVoter();

        foreach (
            [
            OwnerVoter::VIEW,
            OwnerVoter::EDIT,
            OwnerVoter::DELETE,
            ] as $permission
        ) {
            self::assertSame(
                VoterInterface::ACCESS_GRANTED,
                $voter->vote(
                    $this->createToken($user),
                    $workout,
                    [$permission]
                )
            );
        }
    }

    public function testOtherUserHasNoAccess(): void
    {
        $owner = $this->createUser(1);
        $other = $this->createUser(2);

        $workout = new Workout();
        $workout->setUser($owner);

        $voter = new OwnerVoter();

        foreach (
            [
            OwnerVoter::VIEW,
            OwnerVoter::EDIT,
            OwnerVoter::DELETE,
            ] as $permission
        ) {
            self::assertSame(
                VoterInterface::ACCESS_DENIED,
                $voter->vote(
                    $this->createToken($other),
                    $workout,
                    [$permission]
                )
            );
        }
    }

    public function testAdminHasNoAccessToPrivateData(): void
    {
        $owner = $this->createUser(1);
        $admin = $this->createUser(2, ['ROLE_ADMIN']);

        $workout = new Workout();
        $workout->setUser($owner);

        $voter = new OwnerVoter();

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $voter->vote(
                $this->createToken($admin),
                $workout,
                [OwnerVoter::VIEW]
            )
        );
    }

    public function testDefaultExerciseIsReadOnly(): void
    {
        $user = $this->createUser(1);
        $exercise = new Exercise();
        $voter = new OwnerVoter();

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            $voter->vote(
                $this->createToken($user),
                $exercise,
                [OwnerVoter::VIEW]
            )
        );

        foreach (
            [
            OwnerVoter::EDIT,
            OwnerVoter::DELETE,
            ] as $permission
        ) {
            self::assertSame(
                VoterInterface::ACCESS_DENIED,
                $voter->vote(
                    $this->createToken($user),
                    $exercise,
                    [$permission]
                )
            );
        }
    }
}
