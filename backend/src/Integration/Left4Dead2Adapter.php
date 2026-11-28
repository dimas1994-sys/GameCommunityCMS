<?php

declare(strict_types=1);

namespace App\Integration;

final class Left4Dead2Adapter extends SourceQueryGameBridge
{
    public function getGameKey(): string { return 'l4d2'; }
    public function getCapabilities(): array { return ['source_query', 'server_status', 'map', 'player_count', 'player_list']; }
}
