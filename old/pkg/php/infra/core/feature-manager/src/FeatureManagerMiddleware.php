<?php

namespace Init\Core\FeatureManager;

use Closure;
use Illuminate\Http\Request;

class FeatureManagerMiddleware
{
  /**
   * @param string $featur
   * @param string $resolver
   */
  public function handle(Request $request, Closure $next, string $feature, string $resolver)
  {
    /** @var FeatureManagerInterface $manager */
    $manager = app($resolver);

    if ($manager->isUnavailable($feature)) {
      return response()->json(['message' => 'Not found'], 404);
    }

    if ($manager->isLocked($feature)) {
      return response()->json(['message' => 'Not allowed'], 403);
    }


    return $next($request);
  }
}
