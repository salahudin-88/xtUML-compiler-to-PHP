<?php

declare(strict_types=1);

namespace XtUmlCompiler\Model;

final readonly class OperationModel
{
    /**
     * @param list<ParameterModel> $parameters
     */
    public function __construct(
        public string $name,
        public string $visibility,
        public bool $static,
        public array $parameters,
        public string $returnType,
        public bool $returnNullable
    ) {
    }
}
