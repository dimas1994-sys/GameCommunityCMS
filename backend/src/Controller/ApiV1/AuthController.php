<?php

declare(strict_types=1);

namespace App\Controller\ApiV1;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

#[Route('/api/v1/auth')]
final class AuthController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $users,
        private UserPasswordHasherInterface $passwordHasher,
        private AuditLogger $auditLogger,
        private MailerInterface $mailer,
        private TokenStorageInterface $tokenStorage,
    ) {}

    #[Route('/register', name: 'api_v1_auth_register', methods: ['POST'])]
    public function register(Request $request): JsonResponse
    {
        $data = json_decode((string) $request->getContent(), true);
        $email = is_string($data['email'] ?? null) ? strtolower(trim($data['email'])) : '';
        $displayName = is_string($data['displayName'] ?? null) ? trim($data['displayName']) : '';
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $displayName === '' || strlen($password) < 12) {
            return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'A valid email, display name, and 12-character password are required.']], 422);
        }
        if ($this->users->findByEmail($email)) {
            return new JsonResponse(['error' => ['code' => 'EMAIL_EXISTS', 'message' => 'An account with this email already exists.']], 409);
        }

        $user = (new User())->setEmail($email)->setDisplayName($displayName);
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));
        $verificationToken = bin2hex(random_bytes(32));
        $user->setVerificationTokenHash(hash('sha256', $verificationToken));
        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->auditLogger->log('auth.register', $user, 'User');
        $this->sendVerificationEmail($email, $displayName, $verificationToken);

        return new JsonResponse(['data' => $user->toArray(), 'meta' => ['verificationEmailSent' => true]], 201);
    }

    #[Route('/login', name: 'api_v1_auth_login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        $data = json_decode((string) $request->getContent(), true);
        $email = is_string($data['email'] ?? null) ? strtolower(trim($data['email'])) : '';
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';
        $user = $this->users->findByEmail($email);

        if (!$user || !$user->isActive() || !$this->passwordHasher->isPasswordValid($user, $password)) {
            return new JsonResponse(['error' => ['code' => 'INVALID_CREDENTIALS', 'message' => 'Invalid credentials or suspended account.']], 401);
        }

        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        $this->tokenStorage->setToken($token);
        $request->getSession()->set('_security_main', serialize($token));
        $this->auditLogger->log('auth.login', $user, 'User');
        return new JsonResponse(['data' => $user->toArray()]);
    }

    #[Route('/logout', name: 'api_v1_auth_logout', methods: ['POST'])]
    public function logout(Request $request): JsonResponse
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        if ($user instanceof User) {
            $this->auditLogger->log('auth.logout', $user, 'User');
        }
        $this->tokenStorage->setToken(null);
        $request->getSession()->invalidate();
        return new JsonResponse(['data' => ['loggedOut' => true]]);
    }

    #[Route('/me', name: 'api_v1_auth_me', methods: ['GET'])]
    public function me(Request $request): JsonResponse
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Authentication required.']], 401);
        }
        return new JsonResponse(['data' => $user->toArray()]);
    }

    #[Route('/account', name: 'api_v1_auth_account', methods: ['PATCH'])]
    public function account(Request $request): JsonResponse
    {
        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Authentication required.']], 401);
        }
        $data = json_decode((string) $request->getContent(), true);
        $displayName = $data['displayName'] ?? null;
        $avatar = $data['avatar'] ?? null;
        if ($displayName !== null) {
            if (!is_string($displayName) || trim($displayName) === '') {
                return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'displayName must not be empty.']], 422);
            }
            $user->setDisplayName($displayName);
        }
        if ($avatar !== null) {
            if (!is_string($avatar) || strlen($avatar) > 255) {
                return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'avatar must be a valid URL string.']], 422);
            }
            $user->setAvatar($avatar);
        }
        $this->entityManager->flush();
        $this->auditLogger->log('auth.account_updated', $user, 'User');
        return new JsonResponse(['data' => $user->toArray()]);
    }

    #[Route('/verify', name: 'api_v1_auth_verify', methods: ['GET'])]
    public function verify(Request $request): JsonResponse
    {
        $token = (string) $request->query->get('token', '');
        if ($token === '') {
            return new JsonResponse(['error' => ['code' => 'INVALID_TOKEN', 'message' => 'Verification token is required.']], 400);
        }
        $hash = hash('sha256', $token);
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['verificationTokenHash' => $hash]);
        if (!$user) {
            return new JsonResponse(['error' => ['code' => 'INVALID_TOKEN', 'message' => 'Verification token is invalid or expired.']], 400);
        }
        $user->setVerifiedAt(new \DateTimeImmutable())->setVerificationTokenHash(null);
        $this->entityManager->flush();
        $this->auditLogger->log('auth.email_verified', $user, 'User');
        return new JsonResponse(['data' => ['verified' => true]]);
    }

    #[Route('/forgot-password', name: 'api_v1_auth_forgot_password', methods: ['POST'])]
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = json_decode((string) $request->getContent(), true);
        $email = is_string($data['email'] ?? null) ? strtolower(trim($data['email'])) : '';
        $user = $this->users->findByEmail($email);
        if ($user && $user->isActive()) {
            $token = bin2hex(random_bytes(32));
            $user->setPasswordResetTokenHash(hash('sha256', $token));
            $user->setPasswordResetExpiresAt(new \DateTimeImmutable('+1 hour'));
            $this->entityManager->flush();
            $this->mailer->send((new Email())
                ->from($this->mailFrom())
                ->to($user->getEmail())
                ->subject('Game Community CMS password reset')
                ->text("Reset token: {$token}\nThis token expires in one hour."));
            $this->auditLogger->log('auth.password_reset_requested', $user, 'User');
        }
        return new JsonResponse(['data' => ['message' => 'If the account exists, reset instructions were sent.']]);
    }

    #[Route('/reset-password', name: 'api_v1_auth_reset_password', methods: ['POST'])]
    public function resetPassword(Request $request): JsonResponse
    {
        $data = json_decode((string) $request->getContent(), true);
        $token = is_string($data['token'] ?? null) ? $data['token'] : '';
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';
        if (strlen($password) < 12) {
            return new JsonResponse(['error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Password must contain at least 12 characters.']], 422);
        }
        $hash = hash('sha256', $token);
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['passwordResetTokenHash' => $hash]);
        if (!$user || $user->getPasswordResetExpiresAt() === null || $user->getPasswordResetExpiresAt() <= new \DateTimeImmutable()) {
            return new JsonResponse(['error' => ['code' => 'INVALID_TOKEN', 'message' => 'Reset token is invalid or expired.']], 400);
        }
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));
        $user->setPasswordResetTokenHash(null)->setPasswordResetExpiresAt(null);
        $this->entityManager->flush();
        $this->auditLogger->log('auth.password_reset', $user, 'User');
        return new JsonResponse(['data' => ['passwordReset' => true]]);
    }

    private function sendVerificationEmail(string $email, string $name, string $token): void
    {
        $this->mailer->send((new Email())
            ->from($this->mailFrom())
            ->to($email)
            ->subject('Verify your Game Community CMS account')
            ->text("Hello {$name},\n\nVerification token: {$token}\n"));
    }

    private function mailFrom(): string
    {
        return $_ENV['MAILER_FROM'] ?? 'noreply@example.invalid';
    }
}
