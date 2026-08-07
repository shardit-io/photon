<?php

declare(strict_types=1);

namespace Init\Photon\PhpStan\Rules;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Init\Photon\VersionedState\Projector;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @implements Rule<Expr>
 */
class NoDirectWritesInFilament implements Rule
{
    private const MODEL_INSTANCE_METHODS = [
        'save',
        'update',
        'delete',
        'forceSave',
        'forceDelete',
        'increment',
        'decrement',
    ];

    private const BUILDER_METHODS = [
        'create',
        'update',
        'delete',
        'insert',
        'insertOrIgnore',
        'insertGetId',
        'insertUsing',
        'insertOrIgnoreUsing',
        'upsert',
        'updateOrInsert',
        'updateOrCreate',
        'firstOrCreate',
        'increment',
        'decrement',
    ];

    private const MODEL_STATIC_METHODS = [
        'create',
        'updateOrCreate',
        'firstOrCreate',
    ];

    public function __construct(
        private readonly ReflectionProvider $reflectionProvider,
    ) {}

    public function getNodeType(): string
    {
        return Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $scope->isInClass() || ! $this->shouldInspectScope($scope) || $this->isAllowedProjectorScope($scope)) {
            return [];
        }

        if ($node instanceof MethodCall) {
            return $this->processMethodCall($node, $scope);
        }

        if ($node instanceof StaticCall) {
            return $this->processStaticCall($node, $scope);
        }

        return [];
    }

    protected function shouldInspectScope(Scope $scope): bool
    {
        $class = $scope->getClassReflection();
        if ($class === null) {
            return false;
        }

        $className = $class->getName();

        if (str_contains($className, '\\Filament\\')) {
            return true;
        }

        $pathFragment = DIRECTORY_SEPARATOR.'Filament'.DIRECTORY_SEPARATOR;

        return str_contains($scope->getFile(), $pathFragment);
    }

    /**
     * @return list<\PHPStan\Rules\IdentifierRuleError>
     */
    private function processMethodCall(MethodCall $node, Scope $scope): array
    {
        if (! $node->name instanceof Node\Identifier) {
            return [];
        }

        $methodName = $node->name->toString();
        $receiverClasses = $scope->getType($node->var)->getObjectClassNames();

        if ($receiverClasses === []) {
            return [];
        }

        if (in_array($methodName, self::MODEL_INSTANCE_METHODS, true) && $this->isSubtypeOfAny($receiverClasses, Model::class)) {
            return [$this->forbiddenWriteError($scope, $methodName)];
        }

        if (in_array($methodName, self::BUILDER_METHODS, true) && $this->isSubtypeOfAny($receiverClasses, EloquentBuilder::class, QueryBuilder::class)) {
            return [$this->forbiddenWriteError($scope, $methodName)];
        }

        return [];
    }

    /**
     * @return list<\PHPStan\Rules\IdentifierRuleError>
     */
    private function processStaticCall(StaticCall $node, Scope $scope): array
    {
        if (! $node->name instanceof Node\Identifier || ! $node->class instanceof Node\Name) {
            return [];
        }

        $methodName = $node->name->toString();

        if (! in_array($methodName, self::MODEL_STATIC_METHODS, true)) {
            return [];
        }

        $className = ltrim($scope->resolveName($node->class), '\\');

        if (! $this->isSubtypeOf($className, Model::class)) {
            return [];
        }

        return [$this->forbiddenWriteError($scope, $methodName)];
    }

    private function forbiddenWriteError(Scope $scope, string $methodName): \PHPStan\Rules\IdentifierRuleError
    {
        $className = $scope->getClassReflection()?->getName() ?? '(unknown class)';
        $functionName = $scope->getFunctionName() ?? '(closure)';

        return RuleErrorBuilder::message(sprintf(
            'Direct database write via [%s()] is forbidden in [%s::%s()]. Route writes through versioned-state events and projector-owned projections instead.',
            $methodName,
            $className,
            $functionName,
        ))
            ->identifier('photon.directWrite')
            ->tip(sprintf(
                'Only %s subclasses are allowed to perform direct projection writes.',
                Projector::class,
            ))
            ->build();
    }

    private function isAllowedProjectorScope(Scope $scope): bool
    {
        $class = $scope->getClassReflection();

        if ($class === null) {
            return false;
        }

        $className = $class->getName();

        return $className === Projector::class || $class->isSubclassOf(Projector::class);
    }

    private function isSubtypeOfAny(array $classes, string ...$targets): bool
    {
        foreach ($classes as $className) {
            foreach ($targets as $target) {
                if ($this->isSubtypeOf($className, $target)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function isSubtypeOf(string $className, string $target): bool
    {
        $className = ltrim($className, '\\');
        $target = ltrim($target, '\\');

        if (! $this->reflectionProvider->hasClass($className)) {
            return false;
        }

        $reflection = $this->reflectionProvider->getClass($className);

        return $reflection->getName() === $target || $reflection->isSubclassOf($target);
    }
}
