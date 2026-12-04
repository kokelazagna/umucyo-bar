<?php

namespace App\Support\Tenancy;

use InvalidArgumentException;

/**
 * The organization the current request, job or command works for.
 *
 * CLAUDE.md §7: the organization comes ONLY from the authenticated server
 * session (B3 middleware sets it from the active membership), never from
 * request input, URLs, hidden fields or offline payloads. Bound as a scoped
 * singleton, so it starts empty for every request and job.
 *
 * Fails closed: tenant models refuse to query or insert while it is empty.
 */
final class TenantContext
{
    private ?int $organizationId = null;

    public static function current(): self
    {
        return app(self::class);
    }

    public function set(int $organizationId): void
    {
        if ($organizationId <= 0) {
            throw new InvalidArgumentException('An organization id must be a positive integer.');
        }

        $this->organizationId = $organizationId;
    }

    public function clear(): void
    {
        $this->organizationId = null;
    }

    public function has(): bool
    {
        return $this->organizationId !== null;
    }

    public function id(): ?int
    {
        return $this->organizationId;
    }

    /** The organization id, or an exception when none is set. */
    public function require(): int
    {
        return $this->organizationId ?? throw new TenantContextMissing;
    }

    /**
     * Run a callback for one organization and restore the previous context
     * afterwards (for trusted server code such as scheduled jobs).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runFor(int $organizationId, callable $callback): mixed
    {
        $previous = $this->organizationId;
        $this->set($organizationId);

        try {
            return $callback();
        } finally {
            $this->organizationId = $previous;
        }
    }
}
