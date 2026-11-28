<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Extension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:extensions:list', description: 'List installed CMS extensions')]
final class ExtensionCommand extends Command
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $extensions = $this->entityManager->getRepository(Extension::class)->findBy([], ['type' => 'ASC', 'name' => 'ASC']);
        if (!$extensions) {
            $io->note('No extensions are installed.');
            return Command::SUCCESS;
        }
        $rows = array_map(static fn (Extension $extension) => [
            $extension->getKey(),
            $extension->getName(),
            $extension->getVersion(),
            $extension->getType(),
            $extension->isActive() ? 'active' : 'inactive',
        ], $extensions);
        $io->table(['ID', 'Name', 'Version', 'Type', 'State'], $rows);
        return Command::SUCCESS;
    }
}
