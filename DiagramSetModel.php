<?php

declare(strict_types=1);

namespace XtUmlCompiler\Model;

final readonly class DiagramSetModel
{
    /**
     * @param list<array{name: string, actor: string}> $useCases
     * @param list<array{name: string, initial: string, nodes: list<array{name: string, type: string}>, transitions: list<array{from: string, to: string, label: string}>}> $activities
     * @param list<array{name: string, participants: list<string>, messages: list<array{from: string, to: string, message: string}>}> $interactions
     * @param list<array{name: string, initial: string, nodes: list<array{name: string, type: string, interaction: ?string}>, transitions: list<array{from: string, to: string, label: string}>}> $interactionOverviews
     */
    public function __construct(
        public array $useCases,
        public array $activities,
        public array $interactions,
        public array $interactionOverviews
    ) {
    }
}
