<?php

declare(strict_types=1);

namespace Akki\SyliusSlimpayPlugin\Tests\Fixture;

use Sylius\Abstraction\StateMachine\StateMachineInterface;

/** State machine factice : note les transitions demandées, `can()` répond `$allowed`. */
final class RecordingStateMachine implements StateMachineInterface
{
    /** @var list<array{object, string, string}> */
    public array $applied = [];

    public function __construct(private readonly bool $allowed = true)
    {
    }

    public function can(object $subject, string $graphName, string $transition): bool
    {
        return $this->allowed;
    }

    public function apply(object $subject, string $graphName, string $transition, array $context = []): void
    {
        $this->applied[] = [$subject, $graphName, $transition];
    }

    public function getEnabledTransitions(object $subject, string $graphName): array
    {
        return [];
    }

    public function getTransitionFromState(object $subject, string $graphName, string $fromState): ?string
    {
        return null;
    }

    public function getTransitionToState(object $subject, string $graphName, string $toState): ?string
    {
        return null;
    }
}
