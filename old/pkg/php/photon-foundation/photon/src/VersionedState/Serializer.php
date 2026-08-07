<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Exceptions\EventTypeMismatchException;
use Init\Photon\VersionedState\Exceptions\SchemaVersionMismatchException;
use Init\Photon\VersionedState\Pii\EncryptedField;
use Init\Photon\VersionedState\Pii\Exceptions\PiiCiphertextCorruptedException;
use Init\Photon\VersionedState\Pii\PiiFieldOwnershipResolver;
use Init\Photon\VersionedState\Pii\PiiKeyStore;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;
use SodiumException;
use Throwable;

/**
 * JSON envelope round-trip for events. Envelope shape mirrors the
 * photon_events table columns so slice #5's EventStore can persist rows
 * without an additional mapping layer.
 *
 * Envelope:
 *   {
 *     "event_type":     fully-qualified class name (or an alias supplied by
 *                       PersistsAsEventType),
 *     "event_id":       UUIDv7,
 *     "schema_version": int (stamped from $eventClass::schemaVersion()),
 *     "payload":        { readonly subclass props },
 *     "metadata":       EventMetadata::toArray()
 *   }
 *
 * On read, schema_version mismatch throws SchemaVersionMismatchException —
 * slice #7's upcaster registry will hook here to migrate forward.
 */
final class Serializer
{
    private const PII_ENVELOPE_VERSION = 1;

    private readonly ?PiiKeyStore $piiKeyStore;

    private readonly PiiFieldOwnershipResolver $piiFieldOwnership;

    public function __construct(
        ?PiiKeyStore $piiKeyStore = null,
        ?PiiFieldOwnershipResolver $piiFieldOwnership = null,
    ) {
        $this->piiKeyStore = $piiKeyStore;
        $this->piiFieldOwnership = $piiFieldOwnership ?? new PiiFieldOwnershipResolver(new EventTypeRegistry);
    }

    public function toJson(Event $event): string
    {
        return json_encode($this->toArray($event), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array<string, mixed>
     */
    public function toAuditExportPayload(Event $event): array
    {
        $payload = [];
        $reflection = new ReflectionClass($event);

        foreach ($reflection->getProperties() as $property) {
            if ($property->getDeclaringClass()->getName() === Event::class) {
                continue;
            }
            if ($property->isStatic()) {
                continue;
            }

            $payload[$property->getName()] = $this->normalizeAuditExportValue(
                $property->getValue($event),
            );
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Event $event): array
    {
        return [
            'event_type' => $event instanceof PersistsAsEventType
                ? $event->persistedEventType()
                : $event::class,
            'event_id' => $event->eventId,
            'schema_version' => $event::schemaVersion(),
            'payload' => $this->extractPayload($event),
            'metadata' => $event->metadata->toArray(),
        ];
    }

    /**
     * @param  class-string<Event>  $eventClass
     */
    public function fromJson(string $json, string $eventClass): Event
    {
        /** @var array<string, mixed> $envelope */
        $envelope = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return $this->fromArray($envelope, $eventClass);
    }

    /**
     * @param  array<string, mixed>  $envelope
     * @param  class-string<Event>  $eventClass
     */
    public function fromArray(array $envelope, string $eventClass): Event
    {
        $foundType = isset($envelope['event_type']) ? (string) $envelope['event_type'] : null;
        if ($foundType !== null && $foundType !== $eventClass) {
            throw EventTypeMismatchException::between($eventClass, $foundType);
        }

        $expected = $eventClass::schemaVersion();
        $found = (int) ($envelope['schema_version'] ?? 0);

        if ($found !== $expected) {
            throw SchemaVersionMismatchException::between($eventClass, $expected, $found);
        }

        /** @var array<string, mixed> $payload */
        $payload = (array) ($envelope['payload'] ?? []);
        $metadata = EventMetadata::fromArray((array) ($envelope['metadata'] ?? []));
        $eventId = isset($envelope['event_id']) ? (string) $envelope['event_id'] : null;

        return $this->hydrate($eventClass, $payload, $metadata, $eventId);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function hydrate(string $eventClass, array $payload, EventMetadata $metadata, ?string $eventId): Event
    {
        $reflection = new ReflectionClass($eventClass);
        $instance = $reflection->newInstanceWithoutConstructor();

        $eventReflection = new ReflectionClass(Event::class);
        $eventReflection->getProperty('eventId')->setValue($instance, $eventId ?? (string) Str::uuid7());
        $eventReflection->getProperty('metadata')->setValue($instance, $metadata);

        // Two-pass hydration: non-PII properties first so that any subject ids
        // they expose are visible when getPiiSubjects() runs. EncryptedField
        // properties are then decrypted using the resolved subject map.
        $deferred = [];
        foreach ($reflection->getProperties() as $property) {
            if ($property->getDeclaringClass()->getName() === Event::class) {
                continue;
            }
            if ($property->isStatic()) {
                continue;
            }

            $name = $property->getName();
            if (! array_key_exists($name, $payload)) {
                continue;
            }

            if ($this->piiFieldOwnership->isEncryptedFieldProperty($property)) {
                $deferred[] = [$property, $name, $payload[$name]];

                continue;
            }

            $property->setValue($instance, $this->coerce($property, $payload[$name]));
        }

        $piiSubjects = $this->piiFieldOwnership->subjectMapForEvent($instance);

        foreach ($deferred as [$property, $name, $value]) {
            $property->setValue(
                $instance,
                $this->hydrateEncryptedField($eventClass, $name, $piiSubjects, $value),
            );
        }

        if ($instance instanceof ValidatesHydratedState) {
            $instance->assertHydratedState();
        }

        return $instance;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractPayload(Event $event): array
    {
        $payload = [];
        $reflection = new ReflectionClass($event);
        $piiSubjects = $this->piiFieldOwnership->subjectMapForEvent($event);

        foreach ($reflection->getProperties() as $property) {
            if ($property->getDeclaringClass()->getName() === Event::class) {
                continue;
            }
            if ($property->isStatic()) {
                continue;
            }

            $name = $property->getName();
            $value = $property->getValue($event);

            if ($value instanceof EncryptedField) {
                $payload[$name] = $this->encryptForPayload($event::class, $name, $piiSubjects, $value);

                continue;
            }

            $payload[$name] = $this->normalizePayloadValue($value);
        }

        return $payload;
    }

    /**
     * @param  array<string, string>  $piiSubjects
     * @return array<string, mixed>
     */
    private function encryptForPayload(string $eventClass, string $propertyName, array $piiSubjects, EncryptedField $field): array
    {
        if ($field->isShredded()) {
            return $field->toArray();
        }

        $subject = $this->piiFieldOwnership->resolveSubject($propertyName, $piiSubjects, $field);

        if ($this->piiKeyStore === null || $subject === null) {
            return $field->toArray();
        }

        $key = $this->piiKeyStore->getOrCreate($subject);
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $ad = sprintf('%s::%s', $eventClass, $propertyName);
        $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            $field->reveal(),
            $ad,
            $nonce,
            $key,
        );

        return [
            EncryptedField::ENVELOPE_MARKER => true,
            'v' => self::PII_ENVELOPE_VERSION,
            'subject' => $subject,
            'nonce' => base64_encode($nonce),
            'ciphertext' => base64_encode($ciphertext),
        ];
    }

    /**
     * @param  array<string, string>  $piiSubjects
     */
    private function hydrateEncryptedField(string $eventClass, string $propertyName, array $piiSubjects, mixed $value): ?EncryptedField
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof EncryptedField) {
            return $value;
        }

        if (! is_array($value)) {
            throw new \UnexpectedValueException(sprintf(
                'Property %s::$%s expects an EncryptedField envelope; got %s.',
                $eventClass,
                $propertyName,
                get_debug_type($value),
            ));
        }

        $subject = isset($value['subject']) ? (string) $value['subject'] : '';
        $mappedSubject = $piiSubjects[$propertyName] ?? ($piiSubjects['*'] ?? null);
        if ($mappedSubject !== null && $mappedSubject !== '') {
            $subject = $mappedSubject;
        }

        if (! empty($value['shredded'])) {
            return EncryptedField::shredded($subject);
        }

        if (array_key_exists('ciphertext', $value)) {
            if ($this->piiKeyStore === null) {
                throw new \LogicException(sprintf(
                    'Cannot decrypt EncryptedField %s::$%s: no PiiKeyStore is bound on the Serializer.',
                    $eventClass,
                    $propertyName,
                ));
            }

            $key = $this->piiKeyStore->get($subject);

            if ($key === null) {
                return EncryptedField::shredded($subject);
            }

            $nonce = base64_decode((string) ($value['nonce'] ?? ''), true);
            $ciphertext = base64_decode((string) $value['ciphertext'], true);

            if ($nonce === false || $ciphertext === false) {
                throw PiiCiphertextCorruptedException::for($subject);
            }

            $ad = sprintf('%s::%s', $eventClass, $propertyName);

            try {
                $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
                    $ciphertext,
                    $ad,
                    $nonce,
                    $key,
                );
            } catch (SodiumException $e) {
                throw PiiCiphertextCorruptedException::for($subject, $e);
            } catch (Throwable $e) {
                throw PiiCiphertextCorruptedException::for($subject, $e);
            }

            if ($plaintext === false) {
                throw PiiCiphertextCorruptedException::for($subject);
            }

            return EncryptedField::fromPlaintext($plaintext, $subject);
        }

        if (array_key_exists('plaintext', $value)) {
            return EncryptedField::fromPlaintext((string) $value['plaintext'], $subject);
        }

        throw new \UnexpectedValueException(sprintf(
            'Unrecognised EncryptedField envelope for %s::$%s.',
            $eventClass,
            $propertyName,
        ));
    }

    private function coerce(ReflectionProperty $property, mixed $value): mixed
    {
        $type = $property->getType();
        if (! $type instanceof ReflectionNamedType || $value === null) {
            return $value;
        }

        $className = $type->getName();
        if (enum_exists($className) && is_subclass_of($className, BackedEnum::class)) {
            return $className::from($value);
        }

        if ($type->isBuiltin()) {
            return $value;
        }

        if (is_a($className, DateTimeInterface::class, true) && is_string($value)) {
            return new DateTimeImmutable($value, new DateTimeZone('UTC'));
        }

        if (is_array($value) && method_exists($className, 'fromArray')) {
            return $className::fromArray($value);
        }

        return $value;
    }

    private function normalizePayloadValue(mixed $value): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s.u');
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->normalizePayloadValue($item), $value);
        }

        if (is_object($value) && method_exists($value, 'toArray')) {
            /** @var array<string, mixed>|list<mixed> $array */
            $array = $value->toArray();

            return $this->normalizePayloadValue($array);
        }

        return $value;
    }

    private function normalizeAuditExportValue(mixed $value): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if ($value instanceof EncryptedField) {
            return [
                EncryptedField::ENVELOPE_MARKER => true,
                'state' => $value->isShredded() ? 'shredded' : 'masked',
            ];
        }

        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s.u');
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->normalizeAuditExportValue($item), $value);
        }

        if (is_object($value) && method_exists($value, 'toArray')) {
            /** @var array<string, mixed>|list<mixed> $array */
            $array = $value->toArray();

            return $this->normalizeAuditExportValue($array);
        }

        return $value;
    }
}
