<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Role;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:create-admin', description: 'Create the initial CMS administrator')]
final class CreateAdminCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('email', null, InputOption::VALUE_REQUIRED)
            ->addOption('password', null, InputOption::VALUE_REQUIRED)
            ->addOption('display-name', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = trim((string) $input->getOption('email'));
        $password = (string) $input->getOption('password');
        $displayName = trim((string) $input->getOption('display-name'));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12 || $displayName === '') {
            $io->error('Provide a valid --email, a --display-name, and a password of at least 12 characters.');
            return Command::INVALID;
        }

        $repository = $this->entityManager->getRepository(User::class);
        $role = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => 'ROLE_ADMIN']);
        if (!$role) {
            $role = (new Role())->setName('ROLE_ADMIN')->setDescription('Full CMS administration');
            $this->entityManager->persist($role);
        }

        $user = $repository->findOneBy(['email' => strtolower($email)]);
        if (!$user) {
            $user = (new User())->setEmail($email);
        }
        $user->setDisplayName($displayName)->setVerifiedAt(new \DateTimeImmutable())->setActive(true);
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));
        $user->addAssignedRole($role);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $valid = $this->passwordHasher->isPasswordValid($user, $password);
        $io->success(sprintf('Administrator created: %s (password verification: %s)', $email, $valid ? 'ok' : 'failed'));
        return Command::SUCCESS;
    }
}
