<?php

declare(strict_types=1);

use Init\Photon\CodeGeneration\Aggregates\GeneratedAggregateRegistryEditor;
use Init\Photon\PhpStan\Rules\DraftAwareProjectionRegistrationInspector;

it('detects projection files that reference draft payload columns', function (): void {
    $root = makeDraftAwareInspectorFixture([
        'src/UnregisteredProjection.php' => <<<'PHP'
<?php

use Illuminate\Database\Eloquent\Model;

final class UnregisteredProjection extends Model
{
    protected $casts = [
        'draft_payload' => 'array',
    ];
}
PHP,
    ]);

    $inspector = new DraftAwareProjectionRegistrationInspector();

    expect($inspector->referencesDraftPayload($root.'/src/UnregisteredProjection.php'))->toBeTrue()
        ->and($inspector->referencesDraftPayload($root.'/src/Missing.php'))->toBeFalse();
});

it('collects draft-aware projection registrations from manifests and source registrations', function (): void {
    $root = makeDraftAwareInspectorFixture([
        'src/Generated/generated_aggregates.php' => <<<'PHP'
<?php

return [
    'ManifestPost' => [
        'projection' => 'Tests\\Fixtures\\ManifestProjection',
        'draft_aware' => [
            'table' => 'manifest_posts',
            'primary_key' => 'id',
        ],
    ],
];
PHP,
        'src/RootServiceProvider.php' => <<<'PHP'
<?php

use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistration;

$registration = new DraftAwareProjectionRegistration(
    aggregateType: 'publication',
    projectionClass: \Tests\Fixtures\SourceProjection::class,
    table: 'publications',
);
PHP,
    ]);

    $registered = (new DraftAwareProjectionRegistrationInspector())->registeredProjectionClasses($root);
    $normalized = (new GeneratedAggregateRegistryEditor())->load($root.'/src/Generated/generated_aggregates.php');

    expect($registered)->toHaveKey('Tests\\Fixtures\\ManifestProjection')
        ->and($registered)->toHaveKey('Tests\\Fixtures\\SourceProjection')
        ->and($normalized['ManifestPost']['projection'] ?? null)->toBe('Tests\\Fixtures\\ManifestProjection');
});

/**
 * @param  array<string, string>  $files
 */
function makeDraftAwareInspectorFixture(array $files): string
{
    $root = sys_get_temp_dir().'/photon-draft-aware-'.bin2hex(random_bytes(6));

    register_shutdown_function(static function () use ($root): void {
        deleteDraftAwareInspectorFixture($root);
    });

    foreach ($files as $path => $contents) {
        $target = $root.'/'.$path;
        $directory = dirname($target);

        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($target, $contents);
    }

    return $root;
}

function deleteDraftAwareInspectorFixture(string $root): void
{
    if (!is_dir($root)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($iterator as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }

    rmdir($root);
}
