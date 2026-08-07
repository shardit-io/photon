<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Pii;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventTypeRegistry;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;
use Throwable;

final class PiiFieldOwnershipResolver
{
    /** @var array<string, bool> */
    private array $piiEventTypeCache = [];

    /** @var list<string>|null */
    private ?array $piiEventTypes = null;

    /** @var array<string, list<string>> */
    private array $encryptedFieldNamesByClass = [];

    /** @var array<string, list<\ReflectionProperty>> */
    private array $encryptedFieldPropertiesByClass = [];

    public function __construct(private readonly EventTypeRegistry $types) {}

    public function supportsEventType(string $eventType): bool
    {
        return $this->piiEventTypeCache[$eventType] ??= $this->resolvePiiEventType($eventType);
    }

    /**
     * @return list<string>
     */
    public function supportedEventTypes(): array
    {
        if ($this->piiEventTypes !== null) {
            return $this->piiEventTypes;
        }

        $types = [];

        foreach ($this->types->eventTypes() as $eventType) {
            if ($this->supportsEventType($eventType)) {
                $types[] = $eventType;
            }
        }

        sort($types);

        return $this->piiEventTypes = $types;
    }

    /**
     * @return array<string, string>
     */
    public function subjectMapForEvent(Event $event): array
    {
        if (! $event instanceof HasPiiSubjects) {
            return [];
        }

        return $this->normalizePiiSubjects($event->getPiiSubjects());
    }

    /**
     * @param  array<string, string>  $subjectMap
     */
    public function resolveSubject(string $propertyName, array $subjectMap, EncryptedField $field): ?string
    {
        if (array_key_exists($propertyName, $subjectMap) && $subjectMap[$propertyName] !== '') {
            return $subjectMap[$propertyName];
        }

        if (array_key_exists('*', $subjectMap) && $subjectMap['*'] !== '') {
            return $subjectMap['*'];
        }

        $own = $field->subject();

        return $own !== '' ? $own : null;
    }

    /**
     * @return list<string>
     */
    public function fieldsOwnedBySubject(Event $event, string $subject): array
    {
        if (! $event instanceof HasPiiSubjects) {
            return [];
        }

        $subjectMap = $this->subjectMapForEvent($event);
        $fields = [];

        foreach ($this->encryptedFieldPropertiesForClass($event::class) as $property) {
            $value = $property->getValue($event);

            if (! $value instanceof EncryptedField) {
                continue;
            }

            $owner = $this->resolveSubject($property->getName(), $subjectMap, $value);

            if ($owner === $subject) {
                $fields[] = $property->getName();
            }
        }

        sort($fields);

        return array_values(array_unique($fields));
    }

    public function isEncryptedFieldProperty(ReflectionProperty $property): bool
    {
        $type = $property->getType();

        if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return false;
        }

        $name = $type->getName();

        return $name === EncryptedField::class || is_subclass_of($name, EncryptedField::class);
    }

    /**
     * @param  class-string<Event>  $eventClass
     * @return list<string>
     */
    public function encryptedFieldPropertyNamesForClass(string $eventClass): array
    {
        if (isset($this->encryptedFieldNamesByClass[$eventClass])) {
            return $this->encryptedFieldNamesByClass[$eventClass];
        }

        $names = [];

        foreach ($this->encryptedFieldPropertiesForClass($eventClass) as $property) {
            $names[] = $property->getName();
        }

        sort($names);

        return $this->encryptedFieldNamesByClass[$eventClass] = array_values(array_unique($names));
    }

    /**
     * @return list<ReflectionProperty>
     */
    public function encryptedFieldPropertiesForClass(string $eventClass): array
    {
        if (isset($this->encryptedFieldPropertiesByClass[$eventClass])) {
            return $this->encryptedFieldPropertiesByClass[$eventClass];
        }

        $names = [];
        $reflection = new ReflectionClass($eventClass);
        $properties = [];

        foreach ($reflection->getProperties() as $property) {
            if ($property->getDeclaringClass()->getName() === Event::class || $property->isStatic()) {
                continue;
            }

            if ($this->isEncryptedFieldProperty($property)) {
                $property->setAccessible(true);
                $properties[] = $property;
                $names[] = $property->getName();
            }
        }

        sort($names);
        $this->encryptedFieldNamesByClass[$eventClass] = array_values(array_unique($names));
        $this->encryptedFieldPropertiesByClass[$eventClass] = $properties;

        return $this->encryptedFieldPropertiesByClass[$eventClass];
    }

    private function resolvePiiEventType(string $eventType): bool
    {
        try {
            $eventClass = $this->types->classFor($eventType);
        } catch (Throwable) {
            return false;
        }

        return is_subclass_of($eventClass, HasPiiSubjects::class);
    }

    /**
     * @param  array<string, string>|list<string>  $raw
     * @return array<string, string>
     */
    private function normalizePiiSubjects(array $raw): array
    {
        $hasStringKey = false;

        foreach (array_keys($raw) as $key) {
            if (is_string($key)) {
                $hasStringKey = true;

                break;
            }
        }

        if ($hasStringKey) {
            $out = [];

            foreach ($raw as $key => $value) {
                $out[(string) $key] = (string) $value;
            }

            return $out;
        }

        $first = $raw[0] ?? null;

        return $first === null ? [] : ['*' => (string) $first];
    }
}
