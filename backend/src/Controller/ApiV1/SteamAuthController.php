<?php

declare(strict_types=1);

namespace App\Controller\ApiV1;

use App\Entity\SteamAccount;
use App\Entity\User;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

#[Route('/api/v1/auth/steam')]
final class SteamAuthController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AuditLogger $auditLogger,
        private TokenStorageInterface $tokenStorage,
    ) {}

    #[Route('/start', name: 'api_v1_auth_steam_start', methods: ['GET'])]
    public function start(Request $request): RedirectResponse
    {
        $callback = $request->getUriForPath('/api/v1/auth/steam/callback');
        $parameters = [
            'openid.ns' => 'http://specs.openid.net/auth/2.0',
            'openid.mode' => 'checkid_setup',
            'openid.return_to' => $callback,
            'openid.realm' => $request->getSchemeAndHttpHost(),
            'openid.identity' => 'http://specs.openid.net/auth/2.0/identifier_select',
            'openid.claimed_id' => 'http://specs.openid.net/auth/2.0/identifier_select',
        ];
        return new RedirectResponse('https://steamcommunity.com/openid/login?' . http_build_query($parameters));
    }

    #[Route('/callback', name: 'api_v1_auth_steam_callback', methods: ['GET'])]
    public function callback(Request $request): RedirectResponse|JsonResponse
    {
        $mode = (string) $request->query->get('openid_mode', '');
        $claimedId = (string) $request->query->get('openid_claimed_id', '');
        if ($mode !== 'id_res' || !preg_match('#^https://steamcommunity\.com/openid/id/([0-9]{17})$#', $claimedId, $matches)) {
            return new JsonResponse(['error' => ['code' => 'INVALID_STEAM_RESPONSE', 'message' => 'Steam returned an invalid identity response.']], 400);
        }

        $client = HttpClient::create(['timeout' => 8]);
        $parameters = [];
        foreach ($request->query->all() as $key => $value) {
            if (str_starts_with((string) $key, 'openid')) {
                $parameters[(string) $key] = $value;
            }
        }
        $parameters['openid.mode'] = 'check_authentication';
        $parameters = array_combine(
            array_map(static fn (string $key) => str_replace('_', '.', $key), array_keys($parameters)),
            array_values($parameters),
        );
        $response = $client->request('POST', 'https://steamcommunity.com/openid/login', [
            'headers' => ['Content-Type' => 'application/x-www-form-urlencoded'],
            'body' => http_build_query($parameters),
        ]);
        $body = $response->getContent(false);
        if (!str_contains($body, 'is_valid:true')) {
            return new JsonResponse(['error' => ['code' => 'STEAM_VALIDATION_FAILED', 'message' => 'Steam authentication could not be validated.']], 401);
        }

        $steamId64 = $matches[1];
        $steamAccount = $this->entityManager->getRepository(SteamAccount::class)->findOneBy(['steamId64' => $steamId64]);
        $currentUser = $this->tokenStorage->getToken()?->getUser();
        if ($steamAccount && $currentUser instanceof User && $steamAccount->getUser()->getId() !== $currentUser->getId()) {
            return new JsonResponse(['error' => ['code' => 'STEAM_ALREADY_LINKED', 'message' => 'This Steam account is already linked to another CMS account.']], 409);
        }
        if ($steamAccount) {
            $user = $steamAccount->getUser();
        } else {
            $user = $currentUser instanceof User ? $currentUser : $this->createLinkedUser($steamId64);
            $steamAccount = (new SteamAccount())->setUser($user)->setSteamId64($steamId64);
            $this->entityManager->persist($steamAccount);
        }
        $profile = $this->fetchSteamProfile($steamId64);
        $steamAccount->setPersonaName(is_string($profile['personaname'] ?? null) ? $profile['personaname'] : null);
        $steamAccount->setAvatar(is_string($profile['avatarfull'] ?? null) ? $profile['avatarfull'] : null);
        if ($user->getDisplayName() === '' && is_string($profile['personaname'] ?? null)) {
            $user->setDisplayName($profile['personaname']);
        }
        $this->entityManager->flush();

        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        $this->tokenStorage->setToken($token);
        $request->getSession()->set('_security_main', serialize($token));
        $this->auditLogger->log('auth.steam_linked', $user, 'Steam:' . $steamId64);
        return new RedirectResponse('/admin');
    }

    private function createLinkedUser(string $steamId64): User
    {
        $user = (new User())
            ->setEmail('steam-' . $steamId64 . '@steam.local')
            ->setDisplayName('Steam ' . substr($steamId64, -6));
        $user->setPassword(password_hash(bin2hex(random_bytes(32)), PASSWORD_ARGON2ID));
        $this->entityManager->persist($user);
        return $user;
    }

    private function fetchSteamProfile(string $steamId64): array
    {
        $key = $_ENV['STEAM_API_KEY'] ?? '';
        if ($key === '') {
            return [];
        }
        try {
            $client = HttpClient::create(['timeout' => 5]);
            $response = $client->request('GET', 'https://api.steampowered.com/ISteamUser/GetPlayerSummaries/v2/', [
                'query' => ['key' => $key, 'steamids' => $steamId64],
            ]);
            $json = $response->toArray(false);
            return $json['response']['players'][0] ?? [];
        } catch (\Throwable) {
            return [];
        }
    }
}
