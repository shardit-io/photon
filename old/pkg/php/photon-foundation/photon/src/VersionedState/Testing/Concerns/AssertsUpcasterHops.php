<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\Concerns;

use Init\Photon\VersionedState\Upcaster;
use PHPUnit\Framework\Assert;

trait AssertsUpcasterHops
{
    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $expected
     */
    public function assertUpcasts(Upcaster $upcaster, int $fromVersion, array $input, array $expected): void
    {
        $output = $upcaster->upcast($input, $fromVersion);

        Assert::assertEquals(
            $expected,
            $output,
            sprintf(
                'Upcaster %s did not produce the expected payload for hop %d → %d. fromVersion=%d input=%s',
                $upcaster::class,
                $fromVersion,
                $fromVersion + 1,
                $fromVersion,
                json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ),
        );
    }
}
