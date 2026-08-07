<?php

declare(strict_types=1);

namespace Init\Photon\PhpStan\Rules;

use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\If_;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;

final class ReplaySafetyInspector
{
    public function hasSagaReplayGuard(ClassMethod $method, ?Scope $scope = null): bool
    {
        $statement = $this->firstExecutableStatement($method);
        if (! $statement instanceof If_) {
            return false;
        }

        $condition = $statement->cond;
        if (! $condition instanceof MethodCall) {
            return false;
        }

        if (! $condition->name instanceof Node\Identifier || $condition->name->toString() !== 'isReplaying') {
            return false;
        }

        if (! $this->isReplayContextLookup($condition->var, $scope)) {
            return false;
        }

        return $this->ifBodyReturnsOnly($statement);
    }

    public function hasActivityReplayAssertion(ClassMethod $method): bool
    {
        $statement = $this->firstExecutableStatement($method);
        if (! $statement instanceof Stmt\Expression) {
            return false;
        }

        $expression = $statement->expr;
        if (! $expression instanceof StaticCall || ! $expression->class instanceof Name) {
            return false;
        }

        if (! $expression->name instanceof Node\Identifier || $expression->name->toString() !== 'assert') {
            return false;
        }

        return $this->matchesClassName($expression->class->toString(), AssertNoSideEffectsDuringReplay::class);
    }

    private function firstExecutableStatement(ClassMethod $method): ?Stmt
    {
        foreach ($method->stmts ?? [] as $statement) {
            if (! $statement instanceof Stmt\Nop) {
                return $statement;
            }
        }

        return null;
    }

    private function ifBodyReturnsOnly(If_ $if): bool
    {
        if ($if->elseifs !== [] || $if->else !== null) {
            return false;
        }

        foreach ($if->stmts as $statement) {
            if ($statement instanceof Stmt\Nop) {
                continue;
            }

            return $statement instanceof Stmt\Return_;
        }

        return false;
    }

    private function matchesClassName(string $parsed, string $expected): bool
    {
        $parsed = ltrim($parsed, '\\');
        $expected = ltrim($expected, '\\');

        return $parsed === $expected || $parsed === class_basename($expected);
    }

    private function isReplayContextLookup(Expr $expression, ?Scope $scope = null): bool
    {
        if ($expression instanceof FuncCall && $expression->name instanceof Name) {
            if (strtolower($expression->name->toString()) !== 'app') {
                return false;
            }

            $classArg = $expression->args[0]->value ?? null;

            return $classArg instanceof Expr\ClassConstFetch
                && $classArg->class instanceof Name
                && $this->matchesClassName($classArg->class->toString(), ReplayContext::class);
        }

        if (
            ! $expression instanceof PropertyFetch
            || ! $expression->var instanceof Expr\Variable
            || $expression->var->name !== 'this'
            || $scope === null
        ) {
            return false;
        }

        return (new ObjectType(ReplayContext::class))
            ->isSuperTypeOf($scope->getType($expression))
            ->yes();
    }
}
