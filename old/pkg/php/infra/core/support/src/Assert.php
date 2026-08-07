<?php

namespace Init\Core\Support;

final class Assert
{
  /**
   * @template T
   * @param string $class
   * @param class-string<T> $interface
   * @return class-string<T>
   * * @throws \InvalidArgumentException
   */
  public static function ensureIsA(string $class, string $interface): string
  {
    if (!class_exists($class) && !interface_exists($class)) {
      throw new \InvalidArgumentException(
        "Class or interface {$class} does not exist."
      );
    }

    if (!is_a($class, $interface, true)) {
      throw new \InvalidArgumentException(
        "{$class} must implement {$interface}."
      );
    }

    return $class;
  }
}
