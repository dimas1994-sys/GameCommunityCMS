<?php

declare(strict_types=1);

namespace App\Integration;

final class SteamIdentifier
{
    public static function isValid(string $value): bool
    {
        return (bool) preg_match('/^(?:[0-9]{17}|STEAM_[0-5]:[01]:[0-9]{1,10}|\[U:1:[0-9]{1,10}\])$/D', $value);
    }
}
