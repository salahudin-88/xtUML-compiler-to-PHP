<?php

declare(strict_types=1);

namespace XtUmlCompiler\Model;

final readonly class StateMachineModel
{
    /**
     * @param list<string> $states
     * @param list<StateTransitionModel> $transitions
     */
    public function __construct(
        public string $name,
        public string $className,
        public string $initialState,
        public array $states,
        public array $transitions
    ) {
    }
}
