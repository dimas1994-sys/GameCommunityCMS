<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\WebsiteDocument;
use PHPUnit\Framework\TestCase;

final class WebsiteDocumentTest extends TestCase
{
    public function testDocumentHasVersionedStructure(): void
    {
        $document = (new WebsiteDocument())
            ->setTitle('Landing Page')
            ->setSlug('/Landing-Page/')
            ->setDocument([
                'components' => [['id' => 'text-1', 'type' => 'text', 'properties' => ['text' => 'Hello']]],
                'code' => ['html' => '<h1>Hello</h1>', 'css' => 'h1 { color: blue; }', 'javascript' => ''],
            ]);

        $structure = $document->toArray();

        self::assertSame('landing-page', $document->getSlug());
        self::assertSame(1, $structure['document']['schemaVersion']);
        self::assertSame('text', $structure['document']['components'][0]['type']);
        self::assertArrayHasKey('desktop', $structure['document']['responsive']);
    }

    public function testPublishingSetsPublishedStatus(): void
    {
        $document = (new WebsiteDocument())->setTitle('Home')->setSlug('home')->setStatus('published');

        self::assertSame('published', $document->getStatus());
        self::assertNotNull($document->getPublishedAt());
    }
}
