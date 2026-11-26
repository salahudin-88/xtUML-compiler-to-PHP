<?php

declare(strict_types=1);

namespace XtUmlCompiler\Model;

final readonly class ParameterModel
{
    public function __construct(
        public string $name,
        public string $type,
        public bool $nullable
    ) {
    }
}
