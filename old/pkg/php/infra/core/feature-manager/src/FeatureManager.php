<?php

namespace Init\Core\FeatureManager;

abstract class FeatureManager implements FeatureManagerInterface
{
  public function isUnavailable(string $feature): bool
  {
    return $this->handleFeature($feature, FeatureStatus::Unavailable);
  }

  public function isLocked(string $feature): bool
  {
    return $this->handleFeature($feature, FeatureStatus::Locked);
  }

  protected abstract function handleFeature(string $feature, FeatureStatus $status);
}