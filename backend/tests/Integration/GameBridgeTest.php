<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Integration\CounterStrike16Adapter;
use App\Integration\CounterStrike2Adapter;
use PHPUnit\Framework\TestCase;

final class GameBridgeTest extends TestCase
{
    public function testAdaptersDeclareExplicitCapabilities(): void
    {
        $cs16 = new CounterStrike16Adapter();
        $cs2 = new CounterStrike2Adapter();

        self::assertSame('cs16', $cs16->getGameKey());
        self::assertContains('server_status', $cs16->getCapabilities());
        self::assertSame('cs2', $cs2->getGameKey());
        self::assertContains('player_list', $cs2->getCapabilities());
    }

    public function testUnsupportedOperationsReturnAnExplicitResult(): void
    {
        $adapter = new CounterStrike16Adapter();

        $result = $adapter->deliverPrivilege('127.0.0.1', 27015, '76561198000000000', ['group' => 'vip']);

        self::assertFalse($result['supported']);
        self::assertStringContainsString('dedicated', $result['reason']);
    }
}
