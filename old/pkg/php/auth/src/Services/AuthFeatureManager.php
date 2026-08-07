<?php

namespace Init\Auth\Services;

use Init\Auth\Helpers\AuthHelper;
use Init\Core\FeatureManager\FeatureManager;
use Init\Core\FeatureManager\FeatureStatus;

class AuthFeatureManager extends FeatureManager
{
  protected function handleFeature(string $feature, FeatureStatus $status)
  {
    switch ($feature) {
      case "credentials.login":
        return AuthHelper::credentialsLoginStatus() === $status;
      case "credentials.register":
        return AuthHelper::credentialsRegisterStatus() === $status;
      case "credentials.reset_password":
        return AuthHelper::credentialsResetPasswordStatus() === $status;
      case "google.login":
        return AuthHelper::googleLoginStatus() === $status;
      default:
        return false;
    }
  }
}
