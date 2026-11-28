<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Role;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testUserNormalizesEmailAndIncludesAlwaysPresentUserRole(): void
    {
        $user = (new User())->setEmail('  Player@Example.COM ');

        self::assertSame('player@example.com', $user->getEmail());
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertSame('player@example.com', $user->getUserIdentifier());
    }

    public function testAssignedRoleIsUniqueAndAccountCanBeSuspended(): void
    {
        $role = (new Role())->setName('role_moderator');
        $user = (new User())->setEmail('player@example.com')->setDisplayName('Player');
        $user->addAssignedRole($role)->addAssignedRole($role)->setActive(false);

        self::assertSame(['ROLE_USER', 'ROLE_MODERATOR'], $user->getRoles());
        self::assertFalse($user->isActive());
    }
}
