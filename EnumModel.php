<?php

declare(strict_types=1);

namespace XtUmlCompiler\Model;

final readonly class EnumModel
{
    /**
     * @param list<EnumCaseModel> $cases
     */
    public function __construct(
        public string $name,
        public array $cases
    ) {
    }
}
