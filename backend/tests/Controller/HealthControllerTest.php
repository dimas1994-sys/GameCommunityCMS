<?php

/*
 * SPDX-License-Identifier: GPL-3.0-or-later
 * Copyright (c) Game Community CMS contributors
 */

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthControllerTest extends WebTestCase
{
    public function testHealthEndpointReturnsOk(): void
    {
        $client = static::createClient();
        $client->request('GET', '/healthz');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/json');
        self::assertJsonStringEqualsJsonString(
            '{"status":"ok","service":"Game Community CMS API"}',
            (string) $client->getResponse()->getContent(),
        );
    }
}
