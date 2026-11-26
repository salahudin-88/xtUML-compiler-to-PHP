<?php

declare(strict_types=1);

namespace XtUmlCompiler\Model;

final readonly class StateTransitionModel
{
    public function __construct(
        public string $from,
        public string $to,
        public string $event
    ) {
    }
}
