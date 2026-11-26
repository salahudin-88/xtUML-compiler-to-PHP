<?php

declare(strict_types=1);

namespace XtUmlCompiler\Model;

final readonly class ClassModel
{
    /**
     * @param list<AttributeModel> $attributes
     * @param list<OperationModel> $operations
     */
    public function __construct(
        public string $name,
        public ?string $superclass,
        public array $attributes,
        public array $operations
    ) {
    }
}
