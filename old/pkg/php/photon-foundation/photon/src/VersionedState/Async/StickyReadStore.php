<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

final class StickyReadStore
{
    private const SESSION_KEY = 'photon.read_your_writes.sticky';

    /** @var array<string, string> */
    private array $memory = [];

    public function remember(string $surface, mixed $subject, string $lastRecordedEventId): void
    {
        $state = $this->all();
        $state[$this->key($surface, $subject)] = $lastRecordedEventId;
        $this->write($state);
    }

    public function matches(string $surface, mixed $subject, string $lastRecordedEventId): bool
    {
        return ($this->all()[$this->key($surface, $subject)] ?? null) === $lastRecordedEventId;
    }

    public function forget(string $surface, mixed $subject): void
    {
        $state = $this->all();
        unset($state[$this->key($surface, $subject)]);
        $this->write($state);
    }

    /**
     * @return array<string, string>
     */
    private function all(): array
    {
        if (! app()->bound('session.store')) {
            return $this->memory;
        }

        $state = app('session.store')->get(self::SESSION_KEY, []);

        return is_array($state) ? array_filter($state, 'is_string') : [];
    }

    /**
     * @param  array<string, string>  $state
     */
    private function write(array $state): void
    {
        $this->memory = $state;

        if (! app()->bound('session.store')) {
            return;
        }

        app('session.store')->put(self::SESSION_KEY, $state);
    }

    private function key(string $surface, mixed $subject): string
    {
        return sha1($surface.'|'.$this->normalizeSubject($subject));
    }

    private function normalizeSubject(mixed $subject): string
    {
        if (is_scalar($subject) || $subject === null) {
            return (string) $subject;
        }

        $normalized = $this->sortRecursive($subject);
        $json = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return is_string($json) ? $json : serialize($normalized);
    }

    private function sortRecursive(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->sortRecursive($item);
        }

        return $value;
    }
}
