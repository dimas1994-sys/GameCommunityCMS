<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\NavigationItem;
use App\Entity\NewsPost;
use App\Entity\Page;
use PHPUnit\Framework\TestCase;

final class ContentTest extends TestCase
{
    public function testPagePublicationAndSlugAreNormalized(): void
    {
        $page = (new Page())
            ->setTitle('Community Rules')
            ->setSlug('/ Community-Rules /')
            ->setContent('<p>Rules</p>')
            ->setStatus('published');

        self::assertSame('community-rules', $page->getSlug());
        self::assertSame('published', $page->getStatus());
        self::assertNotNull($page->getPublishedAt());
    }

    public function testNewsPostStoresPublishingMetadata(): void
    {
        $post = (new NewsPost())
            ->setTitle('Server Update')
            ->setSlug('/Server-Update/')
            ->setExcerpt('Updated servers')
            ->setContent('<p>Details</p>')
            ->setCategory('Updates')
            ->setStatus('published');

        self::assertSame('server-update', $post->getSlug());
        self::assertSame('Updates', $post->getCategory());
        self::assertSame('published', $post->toArray()['status']);
    }

    public function testNavigationItemPositionIsNormalized(): void
    {
        $item = (new NavigationItem())->setLabel('News')->setUrl('/news')->setPosition(-10)->setActive(true);

        self::assertSame(0, $item->getPosition());
        self::assertTrue($item->isActive());
    }
}
