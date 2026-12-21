<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Thin wrapper over the Symfony session for the scheduler's login state.
 *
 * Keys (same as the Slim version's $_SESSION):
 *   authed, admin, user, event, param, time12, game_id, locked
 */
class SchedSession
{
    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public function session(): SessionInterface
    {
        return $this->requestStack->getSession();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->session()->get($key, $default);
    }

    public function set(string $key, mixed $value): void
    {
        $this->session()->set($key, $value);
    }

    public function has(string $key): bool
    {
        return $this->session()->has($key);
    }

    public function remove(string $key): void
    {
        $this->session()->remove($key);
    }

    /** Ends the session (log off). */
    public function destroy(): void
    {
        $this->session()->invalidate();
    }
}
