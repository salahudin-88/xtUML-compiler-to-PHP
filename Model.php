<?php

declare(strict_types=1);

namespace XtUmlCompiler\Model;

final readonly class Model
{
    /**
     * @param list<ClassModel> $classes
     * @param list<EnumModel> $types
     * @param list<AssociationModel> $associations
     * @param list<StateMachineModel> $stateMachines
     */
    public function __construct(
        public string $domain,
        public string $namespace,
        public array $classes,
        public array $types,
        public array $associations,
        public array $stateMachines,
        public DiagramSetModel $diagrams
    ) {
    }
}
