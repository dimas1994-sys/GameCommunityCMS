<?php

declare(strict_types=1);

namespace App\Integration;

final class CounterStrikeSourceAdapter extends SourceQueryGameBridge
{
    public function getGameKey(): string { return 'css'; }
    public function getCapabilities(): array { return ['source_query', 'server_status', 'map', 'player_count', 'player_list']; }
}
