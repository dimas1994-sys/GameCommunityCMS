<?php

declare(strict_types=1);

namespace App\Integration;

final class CounterStrike2Adapter extends SourceQueryGameBridge
{
    public function getGameKey(): string { return 'cs2'; }
    public function getCapabilities(): array { return ['source_query', 'server_status', 'map', 'player_count', 'player_list']; }
}
