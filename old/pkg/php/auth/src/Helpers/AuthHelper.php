<?php

namespace Init\Auth\Helpers;

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Str;
use Init\Auth\Features\Authorized\Actions\LogoutAction;
use Init\Auth\Features\Authorized\Actions\LogoutAllAction;
use Init\Auth\Features\Authorized\Actions\MeAction;
use Init\Auth\Features\Credentials\Actions\LoginAction;
use Init\Auth\Features\Credentials\Actions\RegisterAction;
use Init\Auth\Features\Credentials\Actions\RestorePasswordAction;
use Init\Auth\Features\Credentials\Actions\RestoreSendAction;
use Init\Auth\Features\Google\Actions\CallbackAction as GoogleCallbackAction;
use Init\Auth\Features\Google\Actions\RedirectAction as GoogleRedirectAction;
use Init\Core\FeatureManager\FeatureMiddlewareFactory;
use Init\Core\FeatureManager\FeatureStatus;
use Init\Core\Support\Assert;

class AuthHelper
{
  /** @return class-string<User> */
  public static function userClass(): string
  {
    return Assert::ensureIsA(
      config('init-auth.models.user'),
      User::class
    );
  }

  /** @return class-string<\Spatie\Permission\Contracts\Role> */
  public static function roleClass(): string
  {
    return Assert::ensureIsA(
      config('init-auth.models.role'),
      \Spatie\Permission\Contracts\Role::class
    );
  }

  /** @return class-string<\Spatie\Permission\Contracts\Permission> */
  public static function permissionClass(): string
  {
    return Assert::ensureIsA(
      config('init-auth.models.permission'),
      \Spatie\Permission\Contracts\Permission::class
    );
  }

  public static function suPermission(): string
  {
    $res = config('init-auth.su_permission');
    if (!is_string($res) || empty($res)) {
      throw new \UnexpectedValueException('Invalid auth.su_permission config value');
    }

    return $res;
  }

  // ============================================================================
  // Credentials Auth Config Helpers
  // ============================================================================
  public static function effectiveCredentialsRegisterStatus(): FeatureStatus
  {
    return FeatureStatus::from(min(self::credentialsRegisterStatus()->value, self::credentialsStatus()->value));
  }

  public static function credentialsStatus(): FeatureStatus
  {
    return config('init-auth.credentials.status', FeatureStatus::Active);
  }

  public static function credentialsRegisterStatus(): FeatureStatus
  {
    $st = config('init-auth.credentials.registration.status', FeatureStatus::Active);
    return FeatureStatus::from(min($st->value, self::credentialsStatus()->value));
  }

  public static function credentialsLoginStatus(): FeatureStatus
  {
    $st = config('init-auth.credentials.login.status', FeatureStatus::Active);
    return FeatureStatus::from(min($st->value, self::credentialsStatus()->value));
  }

  public static function credentialsResetPasswordStatus(): FeatureStatus
  {
    $st = config('init-auth.credentials.reset_password.status', FeatureStatus::Active);
    return FeatureStatus::from(min($st->value, self::credentialsStatus()->value));
  }

  /** @return class-string<LoginAction> */
  public static function credentialsLoginActionClass(): string
  {
    return Assert::ensureIsA(
      config('init-auth.actions.credentials.login', LoginAction::class),
      LoginAction::class
    );
  }

  /** @return class-string<RegisterAction> */
  public static function credentialsRegisterActionClass(): string
  {
    return Assert::ensureIsA(
      config('init-auth.actions.credentials.register', RegisterAction::class),
      RegisterAction::class
    );
  }

  /** @return class-string<RestoreSendAction> */
  public static function credentialsRestoreSendActionClass(): string
  {
    return Assert::ensureIsA(
      config('init-auth.actions.credentials.restore_send', RestoreSendAction::class),
      RestoreSendAction::class
    );
  }

  /** @return class-string<RestorePasswordAction> */
  public static function credentialsRestorePasswordActionClass(): string
  {
    return Assert::ensureIsA(
      config('init-auth.actions.credentials.restore_password', RestorePasswordAction::class),
      RestorePasswordAction::class
    );
  }

  public static function googleStatus(): FeatureStatus
  {
    return config('init-auth.google.status', FeatureStatus::Active);
  }

  public static function googleClientId(): string
  {
    $res = config('init-auth.google.client_id');
    if (! is_string($res) || empty($res)) {
      throw new \UnexpectedValueException('Invalid auth.google.client_id config value');
    }

    return $res;
  }

  public static function googleClientSecret(): string
  {
    $res = config('init-auth.google.client_secret');
    if (! is_string($res) || empty($res)) {
      throw new \UnexpectedValueException('Invalid auth.google.client_secret config value');
    }

    return $res;
  }

  public static function googleRedirect(): string
  {
    $res = config('init-auth.google.redirect', '/api/auth/v1/google/callback');
    if (! is_string($res) || empty($res)) {
      throw new \UnexpectedValueException('Invalid auth.google.redirect config value');
    }

    return $res;
  }

  public static function googleRedirectUrl(): string
  {
    $redirect = self::googleRedirect();

    if (Str::startsWith($redirect, ['http://', 'https://'])) {
      return $redirect;
    }

    return url($redirect);
  }

  /** @return list<string> */
  public static function googleScopes(): array
  {
    $res = config('init-auth.google.scopes', ['openid', 'profile', 'email']);
    if (! is_array($res)) {
      throw new \UnexpectedValueException('Invalid auth.google.scopes config value');
    }

    return array_values(array_filter($res, fn($scope) => is_string($scope) && $scope !== ''));
  }

  public static function googleLoginStatus(): FeatureStatus
  {
    $st = config('init-auth.google.login.status', FeatureStatus::Active);
    return FeatureStatus::from(min($st->value, self::googleStatus()->value));
  }

  /** @return class-string<GoogleRedirectAction> */
  public static function googleRedirectActionClass(): string
  {
    return Assert::ensureIsA(
      config('init-auth.actions.google.redirect', GoogleRedirectAction::class),
      GoogleRedirectAction::class
    );
  }

  /** @return class-string<GoogleCallbackAction> */
  public static function googleCallbackActionClass(): string
  {
    return Assert::ensureIsA(
      config('init-auth.actions.google.callback', GoogleCallbackAction::class),
      GoogleCallbackAction::class
    );
  }

  /** @return class-string<MeAction> */
  public static function authorizedMeActionClass(): string
  {
    return Assert::ensureIsA(
      config('init-auth.actions.authorized.me', MeAction::class),
      MeAction::class
    );
  }

  /** @return class-string<LogoutAction> */
  public static function authorizedLogoutActionClass(): string
  {
    return Assert::ensureIsA(
      config('init-auth.actions.authorized.logout', LogoutAction::class),
      LogoutAction::class
    );
  }

  /** @return class-string<LogoutAllAction> */
  public static function authorizedLogoutAllActionClass(): string
  {
    return Assert::ensureIsA(
      config('init-auth.actions.authorized.logout_all', LogoutAllAction::class),
      LogoutAllAction::class
    );
  }

  // ============================================================================
  // Other helpers
  // ============================================================================

  public static function featureMiddleware(string $feature): string
  {
    return FeatureMiddlewareFactory::create($feature, 'auth.feature_manager');
  }
}
