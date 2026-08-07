<?php

namespace Init\Core\FeatureManager;

class FeatureMiddlewareFactory
{
  public static function create(string $feature, string $manager): string
  {
    return "feature.allowed:{$feature},{$manager}";
  }
}