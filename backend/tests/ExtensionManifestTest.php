<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\TestCase;

final class ExtensionManifestTest extends TestCase
{
    public function testBuiltInManifestFilesAreValidJson(): void
    {
        $files = glob(__DIR__ . '/../config/extensions/*.json');

        self::assertNotEmpty($files);
        foreach ($files as $file) {
            $manifest = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            self::assertArrayHasKey('id', $manifest);
            self::assertArrayHasKey('name', $manifest);
            self::assertArrayHasKey('version', $manifest);
            self::assertArrayHasKey('type', $manifest);
            self::assertArrayHasKey('required_api_version', $manifest);
            self::assertArrayHasKey('permissions', $manifest);
            self::assertContains($manifest['type'], ['module', 'plugin', 'theme', 'block', 'bridge']);
        }
    }
}
