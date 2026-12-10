<?php

namespace App\Services\Guest;

use Illuminate\Support\Str;

/**
 * A guest is only a flag and a few values in the visitor's session. No user row, no account and no row in any
 * table: whatever a guest creates disappears with the session. Values stay plain (numbers, strings, arrays)
 * because the session is stored as JSON.
 */
class GuestSession
{
    private const KEY = 'guest';

    public function active(): bool
    {
        return session()->has(self::KEY);
    }

    /**
     * Begin a guest session. The session id changes so an id planted before sign-in is useless.
     */
    public function start(): void
    {
        session()->regenerate();

        session()->put(self::KEY, [
            'id' => (string) Str::ulid(),
            'started_at' => now()->timestamp,
            'generated' => 0,
            'run' => null,
            'quotes' => [],
        ]);
    }

    public function end(): void
    {
        session()->forget(self::KEY);
    }

    public function id(): string
    {
        return (string) $this->get('id', '');
    }

    /**
     * How many quotes this guest session has created so far.
     */
    public function generated(): int
    {
        return (int) $this->get('generated', 0);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return session()->get(self::KEY.'.'.$key, $default);
    }

    public function put(string $key, mixed $value): void
    {
        session()->put(self::KEY.'.'.$key, $value);
    }
}
