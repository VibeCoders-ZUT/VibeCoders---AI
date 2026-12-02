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
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(name: 'app:create-admin')]
class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct();
        $this->setDescription($this->translator->trans('console.admin_description'));
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $io = new SymfonyStyle($input, $output);

        $io->title($this->translator->trans('console.admin_title'));

        if (!$input->isInteractive()) {
            $io->error($this->translator->trans('console.interactive_required'));

            return Command::FAILURE;
        }

        $email = strtolower(trim((string) $io->ask($this->translator->trans('form.email'))));

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 180
        ) {
            $io->error($this->translator->trans('form.invalid_email'));

            return Command::FAILURE;
        }

        if ($this->userRepository->findOneBy(['email' => $email])) {
            $io->error($this->translator->trans('console.email_taken'));

            return Command::FAILURE;
        }

        $question = new Question($this->translator->trans('console.password_prompt'));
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
                $this->translator->trans('console.password_requirements')
            );

            return Command::FAILURE;
        }

        $confirmation = new Question($this->translator->trans('form.confirm_password'));
        $confirmation->setHidden(true);
        $confirmation->setHiddenFallback(false);

        if ($password !== $io->askQuestion($confirmation)) {
            $io->error($this->translator->trans('console.password_mismatch'));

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

        $io->success($this->translator->trans('console.admin_created'));

        return Command::SUCCESS;
    }
}
