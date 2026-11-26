<?php

declare(strict_types=1);

namespace XtUmlCompiler\Model;

final readonly class EnumCaseModel
{
    public function __construct(
        public string $name,
        public string $value
    ) {
    }
}
