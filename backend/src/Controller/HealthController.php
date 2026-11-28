<?php

/*
 * This file is part of Game Community CMS.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * Copyright (c) Game Community CMS contributors
 */

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController
{
    #[Route('/healthz', name: 'healthz', methods: ['GET'])]
    #[Route('/api/healthz', name: 'api_healthz', methods: ['GET'])]
    public function health(): JsonResponse
    {
        return new JsonResponse([
            'status' => 'ok',
            'service' => 'Game Community CMS API',
        ]);
    }
}
