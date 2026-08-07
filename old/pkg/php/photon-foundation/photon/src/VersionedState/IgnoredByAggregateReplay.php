<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Marker for events that ride an aggregate's stream for a cross-cutting FRAMEWORK
 * concern (e.g. release composition) but carry NO aggregate state. The base
 * {@see Aggregate} skips them during replay instead of demanding an applyXxx
 * method on every aggregate type — so a generic, aggregate-agnostic event (such as
 * the remove-from-release tombstone) need not be taught to Document, Profile,
 * Publication, Product, etc.
 *
 * Such events must also implement {@see DoesNotIncrementAggregateVersion} (they
 * never advance aggregate state); the replay skip makes that doubly certain.
 */
interface IgnoredByAggregateReplay {}
