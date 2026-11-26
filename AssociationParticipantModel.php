<?php

declare(strict_types=1);

namespace XtUmlCompiler\Model;

final readonly class AssociationParticipantModel
{
    public function __construct(
        public string $className,
        public string $role,
        public string $multiplicity
    ) {
    }
}
