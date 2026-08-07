<?php

declare(strict_types=1);

namespace Init\Photon\PhpStan\Rules;

use Illuminate\Database\Eloquent\Model;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<Class_>
 */
final class DraftAwareProjectionRegistrationRule implements Rule
{
    /** @var array<string, true>|null */
    private ?array $registeredProjectionClasses = null;

    public function __construct(
        private readonly ?DraftAwareProjectionRegistrationInspector $inspector = null,
    ) {}

    public function getNodeType(): string
    {
        return Class_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $scope->isInClass()) {
            return [];
        }

        $classReflection = $scope->getClassReflection();
        if ($classReflection === null || ! $classReflection->isSubclassOf(Model::class)) {
            return [];
        }

        $file = $scope->getFile();

        if (! $this->inspector()->referencesDraftPayload($file)) {
            return [];
        }

        $className = $classReflection->getName();

        if (isset($this->registeredProjectionClasses()[$className])) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'Projection [%s] references draft_payload but is not registered in DraftAwareProjectionRegistry.',
                $className,
            ))->identifier('photon.draftAwareProjectionMissing')->build(),
        ];
    }

    /**
     * @return array<string, true>
     */
    private function registeredProjectionClasses(): array
    {
        if ($this->registeredProjectionClasses !== null) {
            return $this->registeredProjectionClasses;
        }

        $packageRoot = dirname(__DIR__, 2);

        return $this->registeredProjectionClasses = $this->inspector()->registeredProjectionClasses($packageRoot);
    }

    private function inspector(): DraftAwareProjectionRegistrationInspector
    {
        return $this->inspector ?? new DraftAwareProjectionRegistrationInspector;
    }
}
