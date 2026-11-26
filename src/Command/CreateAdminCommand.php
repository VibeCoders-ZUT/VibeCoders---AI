<?php

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-admin',
    description: 'Tworzy konto administratora aplikacji Wykresix.'
)]
class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
        private readonly UserPasswordHasherInterface $passwordHasher
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $io = new SymfonyStyle($input, $output);

        $io->title('Wykresix - tworzenie administratora');

        if (!$input->isInteractive()) {
            $io->error('Polecenie wymaga trybu interaktywnego.');

            return Command::FAILURE;
        }

        $email = strtolower(trim((string) $io->ask('Adres e-mail')));

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 180
        ) {
            $io->error('Nieprawidłowy adres e-mail.');

            return Command::FAILURE;
        }

        if ($this->userRepository->findOneBy(['email' => $email])) {
            $io->error('Użytkownik z tym adresem już istnieje.');

            return Command::FAILURE;
        }

        $question = new Question('Podaj hasło');
        $question->setHidden(true);
        $question->setHiddenFallback(false);

        $password = (string) $io->askQuestion($question);

        if (
            strlen($password) < 8
            || strlen($password) > 72
            || !preg_match('/\p{L}/u', $password)
            || !preg_match('/[0-9]/', $password)
        ) {
            $io->error(
                'Hasło musi mieć od 8 do 72 bajtów, literę i cyfrę.'
            );

            return Command::FAILURE;
        }

        $confirmation = new Question('Powtórz hasło');
        $confirmation->setHidden(true);
        $confirmation->setHiddenFallback(false);

        if ($password !== $io->askQuestion($confirmation)) {
            $io->error('Podane hasła nie są identyczne.');

            return Command::FAILURE;
        }

        $user = new User();
        $user->setEmail($email);
        $user->setRoles(['ROLE_ADMIN']);

        $user->setPassword(
            $this->passwordHasher->hashPassword($user, $password)
        );

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success('Konto administratora zostało utworzone.');

        return Command::SUCCESS;
    }
}
