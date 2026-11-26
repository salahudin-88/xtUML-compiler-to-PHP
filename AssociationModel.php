<?php

declare(strict_types=1);

namespace XtUmlCompiler\Model;

final readonly class AssociationModel
{
    /**
     * @param list<AssociationParticipantModel> $participants
     */
    public function __construct(
        public string $name,
        public string $relationshipId,
        public array $participants
    ) {
    }
}
