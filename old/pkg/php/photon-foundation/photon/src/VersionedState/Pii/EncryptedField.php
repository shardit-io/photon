<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Pii;

use Init\Photon\VersionedState\Pii\Exceptions\PiiKeyDestroyedException;
use InvalidArgumentException;

/**
 * Value object marking a field as PII inside an Event payload.
 *
 * In-memory the VO carries plaintext; on persistence the Serializer rewrites
 * the property into an authenticated-encryption envelope routed by the owning
 * Event's getPiiSubjects() map. On read the VO is rehydrated either with
 * decrypted plaintext or, if the per-subject key has been destroyed
 * (crypto-shredding), as a tombstone where reveal() throws.
 */
final class EncryptedField
{
    public const ENVELOPE_MARKER = '__photon_pii__';

    private function __construct(
        private readonly string $subject,
        private readonly ?string $plaintext,
        private readonly bool $shredded,
    ) {}

    public static function of(mixed $plaintext, string $subject): self
    {
        if ($subject === '') {
            throw new InvalidArgumentException('EncryptedField subject must be a non-empty string.');
        }

        return new self(
            subject: $subject,
            plaintext: self::stringifyPlaintext($plaintext),
            shredded: false,
        );
    }

    /**
     * Internal — used by Serializer when rehydrating from a decrypted envelope.
     */
    public static function fromPlaintext(string $plaintext, string $subject): self
    {
        return new self(subject: $subject, plaintext: $plaintext, shredded: false);
    }

    /**
     * Internal — used by Serializer when the subject's key has been destroyed.
     * Reveal() on a shredded field throws; isShredded() returns true.
     */
    public static function shredded(string $subject): self
    {
        return new self(subject: $subject, plaintext: null, shredded: true);
    }

    /**
     * Coerce-path entry for the Serializer. Accepts either a raw plaintext
     * envelope (event NOT implementing HasPiiSubjects — round-trip mode) or
     * an already-decrypted ciphertext envelope. Pure-ciphertext envelopes are
     * NOT decrypted here: that requires PiiKeyStore and happens in Serializer.
     *
     * @param  array<string, mixed>  $row
     */
    public static function fromArray(array $row): self
    {
        $subject = isset($row['subject']) ? (string) $row['subject'] : '';

        if (array_key_exists('plaintext', $row) && $row['plaintext'] !== null) {
            return self::fromPlaintext((string) $row['plaintext'], $subject);
        }

        if (! empty($row['shredded'])) {
            return self::shredded($subject);
        }

        throw new InvalidArgumentException(
            'EncryptedField::fromArray() received a raw ciphertext envelope; '.
            'ciphertext can only be decrypted via the Serializer + PiiKeyStore path.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if ($this->shredded) {
            return [
                self::ENVELOPE_MARKER => true,
                'subject' => $this->subject,
                'shredded' => true,
            ];
        }

        return [
            self::ENVELOPE_MARKER => true,
            'subject' => $this->subject,
            'plaintext' => $this->plaintext,
        ];
    }

    public function subject(): string
    {
        return $this->subject;
    }

    public function isShredded(): bool
    {
        return $this->shredded;
    }

    /**
     * Plaintext from in-memory or post-decrypt VO. Throws if the underlying
     * key has been crypto-shredded — callers wanting to display a redacted
     * placeholder should branch on isShredded() first.
     */
    public function reveal(): string
    {
        if ($this->shredded || $this->plaintext === null) {
            throw PiiKeyDestroyedException::for($this->subject);
        }

        return $this->plaintext;
    }

    private static function stringifyPlaintext(mixed $plaintext): string
    {
        if (is_string($plaintext)) {
            return $plaintext;
        }

        if (is_int($plaintext) || is_float($plaintext) || is_bool($plaintext)) {
            return (string) $plaintext;
        }

        if ($plaintext === null) {
            throw new InvalidArgumentException('EncryptedField plaintext must not be null.');
        }

        if (is_array($plaintext) || (is_object($plaintext) && ! method_exists($plaintext, '__toString'))) {
            return json_encode($plaintext, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return (string) $plaintext;
    }
}
