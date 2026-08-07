<?php

namespace Init\Core\FeatureManager;

interface FeatureManagerInterface
{
  /**
   * @param string $feature
   * @return bool
   */
  public function isUnavailable(string $feature): bool;
  public function isLocked(string $feature): bool;

}
