<?php

declare(strict_types=1);

namespace XtUmlCompiler\Generation;

use XtUmlCompiler\Model\AssociationModel;
use XtUmlCompiler\Model\AssociationParticipantModel;
use XtUmlCompiler\Model\AttributeModel;
use XtUmlCompiler\Model\ClassModel;
use XtUmlCompiler\Model\EnumModel;
use XtUmlCompiler\Model\Model;
use XtUmlCompiler\Model\OperationModel;
use XtUmlCompiler\Model\ParameterModel;
use XtUmlCompiler\Model\StateMachineModel;

final class PhpGenerator
{
    /**
     * @return array<string, string> Relative file paths mapped to PHP source.
     */
    public function generate(Model $model): array
    {
        $namespacePath = str_replace('\\', DIRECTORY_SEPARATOR, $model->namespace);
        $files = [];

        foreach ($model->types as $type) {
            $files[$this->filePath($namespacePath, $type->name)] = $this->generateEnum($model, $type);
        }
        foreach ($model->classes as $class) {
            $files[$this->filePath($namespacePath, $class->name)] = $this->generateClass($model, $class);
        }
        foreach ($model->associations as $association) {
            $files[$this->filePath($namespacePath, $association->name . 'Association')] =
                $this->generateAssociation($model, $association);
        }
        foreach ($model->stateMachines as $stateMachine) {
            $files[$this->filePath($namespacePath, $stateMachine->name)] =
                $this->generateStateMachine($model, $stateMachine);
        }
        $files[$this->filePath($namespacePath, 'ModelVisualization')] = $this->generateVisualization($model);

        return $files;
    }

    private function generateStateMachine(Model $model, StateMachineModel $stateMachine): string
    {
        $canonicalStates = [];
        foreach ($stateMachine->states as $state) {
            $canonicalStates[strtolower($state)] = $state;
        }

        $transitions = [];
        foreach ($stateMachine->transitions as $transition) {
            $transitions[] = [
                'from' => $canonicalStates[strtolower($transition->from)],
                'to' => $canonicalStates[strtolower($transition->to)],
                'event' => $transition->event,
            ];
        }

        $lines = [
            '<?php',
            '',
            'declare(strict_types=1);',
            '',
            'namespace ' . $model->namespace . ';',
            '',
            'final class ' . $stateMachine->name,
            '{',
            '    public const XT_UML_DOMAIN = ' . var_export($model->domain, true) . ';',
            '    public const MODEL_CLASS = ' . var_export($stateMachine->className, true) . ';',
            '    public const INITIAL_STATE = ' . var_export(
                $canonicalStates[strtolower($stateMachine->initialState)],
                true
            ) . ';',
            '    public const STATES = ' . var_export($stateMachine->states, true) . ';',
            '    private const TRANSITIONS = ' . var_export($transitions, true) . ';',
            '',
            '    private string $currentState = self::INITIAL_STATE;',
            '',
            '    public function currentState(): string',
            '    {',
            '        return $this->currentState;',
            '    }',
            '',
            '    public function reset(): void',
            '    {',
            '        $this->currentState = self::INITIAL_STATE;',
            '    }',
            '',
            '    public function canTransition(string $event): bool',
            '    {',
            '        foreach (self::TRANSITIONS as $transition) {',
            '            if ($transition[\'from\'] === $this->currentState && $transition[\'event\'] === $event) {',
            '                return true;',
            '            }',
            '        }',
            '',
            '        return false;',
            '    }',
            '',
            '    public function transition(string $event): string',
            '    {',
            '        foreach (self::TRANSITIONS as $transition) {',
            '            if ($transition[\'from\'] === $this->currentState && $transition[\'event\'] === $event) {',
            '                $this->currentState = $transition[\'to\'];',
            '                return $this->currentState;',
            '            }',
            '        }',
            '',
            '        throw new \\DomainException(sprintf(',
            '            \'Event "%s" is not valid from state "%s" in state machine "%s".\',',
            '            $event,',
            '            $this->currentState,',
            '            ' . var_export($stateMachine->name, true),
            '        ));',
            '    }',
            '}',
        ];

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function generateVisualization(Model $model): string
    {
        $diagramClasses = [];
        foreach ($model->classes as $class) {
            $attributes = [];
            foreach ($class->attributes as $attribute) {
                $attributes[] = [
                    'name' => $attribute->name,
                    'type' => $attribute->type,
                    'visibility' => $attribute->visibility,
                    'nullable' => $attribute->nullable,
                ];
            }

            $operations = [];
            foreach ($class->operations as $operation) {
                $parameters = [];
                foreach ($operation->parameters as $parameter) {
                    $parameters[] = [
                        'name' => $parameter->name,
                        'type' => $parameter->type,
                        'nullable' => $parameter->nullable,
                    ];
                }
                $operations[] = [
                    'name' => $operation->name,
                    'visibility' => $operation->visibility,
                    'static' => $operation->static,
                    'parameters' => $parameters,
                    'returnType' => $operation->returnType,
                    'returnNullable' => $operation->returnNullable,
                ];
            }

            $diagramClasses[] = [
                'name' => $class->name,
                'superclass' => $class->superclass,
                'attributes' => $attributes,
                'operations' => $operations,
            ];
        }

        $diagramAssociations = [];
        foreach ($model->associations as $association) {
            $participants = [];
            foreach ($association->participants as $participant) {
                $participants[] = [
                    'class' => $participant->className,
                    'role' => $participant->role,
                    'multiplicity' => $participant->multiplicity,
                ];
            }
            $diagramAssociations[] = [
                'name' => $association->name,
                'relationshipId' => $association->relationshipId,
                'participants' => $participants,
            ];
        }

        $stateMachines = [];
        foreach ($model->stateMachines as $stateMachine) {
            $transitions = [];
            foreach ($stateMachine->transitions as $transition) {
                $transitions[] = [
                    'from' => $transition->from,
                    'to' => $transition->to,
                    'event' => $transition->event,
                ];
            }
            $stateMachines[] = [
                'name' => $stateMachine->name,
                'class' => $stateMachine->className,
                'initialState' => $stateMachine->initialState,
                'states' => $stateMachine->states,
                'transitions' => $transitions,
            ];
        }

        $data = [
            'classDiagram' => [
                'classes' => $diagramClasses,
                'associations' => $diagramAssociations,
            ],
            'useCaseDiagrams' => $model->diagrams->useCases,
            'activityDiagrams' => $model->diagrams->activities,
            'sequenceDiagrams' => $model->diagrams->interactions,
            'communicationDiagrams' => $model->diagrams->interactions,
            'stateMachineDiagrams' => $stateMachines,
            'interactionOverviewDiagrams' => $model->diagrams->interactionOverviews,
        ];

        $exportedData = implode(
            PHP_EOL,
            array_map(
                static fn(string $line): string => '        ' . $line,
                explode(PHP_EOL, var_export($data, true))
            )
        );
        $exportedData = '        return ' . ltrim($exportedData) . ';';

        $template = <<<'PHP'
<?php

declare(strict_types=1);

namespace __NAMESPACE__;

final class ModelVisualization
{
    public static function toArray(): array
    {
__DATA__
    }

    public static function renderClassDiagramSvg(): string
    {
        $diagram = self::toArray()['classDiagram'];
        $classes = $diagram['classes'];
        $associations = $diagram['associations'];
        $columnCount = min(3, max(1, count($classes)));
        $rowCount = (int) ceil(count($classes) / $columnCount);
        $cardWidth = 250;
        $columnGap = 60;
        $rowGap = 70;
        $rowHeights = array_fill(0, $rowCount, 90);

        foreach ($classes as $index => $class) {
            $row = intdiv($index, $columnCount);
            $rowHeights[$row] = max(
                $rowHeights[$row],
                58 + (count($class['attributes']) + count($class['operations'])) * 21
                    + ($class['superclass'] === null ? 0 : 20)
            );
        }

        $positions = [];
        $rowTops = [];
        $top = 55;
        foreach ($rowHeights as $row => $height) {
            $rowTops[$row] = $top;
            $top += $height + $rowGap;
        }

        foreach ($classes as $index => $class) {
            $row = intdiv($index, $columnCount);
            $column = $index % $columnCount;
            $positions[$class['name']] = [
                'x' => 35 + $column * ($cardWidth + $columnGap),
                'y' => $rowTops[$row],
                'height' => 58 + (count($class['attributes']) + count($class['operations'])) * 21
                    + ($class['superclass'] === null ? 0 : 20),
            ];
        }

        $width = 70 + $columnCount * $cardWidth + ($columnCount - 1) * $columnGap;
        $height = max(120, $top);
        $svg = self::svgStart($width, $height, 'Class diagram');
        $svg .= '<defs><marker id="arrow" markerWidth="8" markerHeight="8" refX="7" refY="4" orient="auto"><path d="M0,0 L8,4 L0,8 z" fill="#7285a7"/></marker></defs>';

        foreach ($associations as $association) {
            $centers = [];
            foreach ($association['participants'] as $participant) {
                $position = $positions[$participant['class']];
                $centers[] = [
                    'x' => $position['x'] + $cardWidth / 2,
                    'y' => $position['y'] + $position['height'] / 2,
                ];
            }
            $centerX = array_sum(array_column($centers, 'x')) / count($centers);
            $centerY = array_sum(array_column($centers, 'y')) / count($centers);

            foreach ($centers as $center) {
                $svg .= sprintf(
                    '<path d="M %.1f %.1f L %.1f %.1f" fill="none" stroke="#7285a7" stroke-width="1.5" marker-end="url(#arrow)"/>',
                    $center['x'],
                    $center['y'],
                    $centerX,
                    $centerY
                );
            }
            $svg .= sprintf(
                '<text x="%.1f" y="%.1f" text-anchor="middle" fill="#364663" font-size="12" font-weight="700" paint-order="stroke" stroke="#fff" stroke-width="5">%s</text>',
                $centerX,
                $centerY - 5,
                self::escapeSvg($association['relationshipId'] . ' ' . $association['name'])
            );
        }

        foreach ($classes as $class) {
            $position = $positions[$class['name']];
            $x = $position['x'];
            $y = $position['y'];
            $svg .= sprintf(
                '<rect x="%d" y="%d" width="%d" height="%d" rx="8" fill="#fff" stroke="#8193b2" stroke-width="1.5"/>',
                $x,
                $y,
                $cardWidth,
                $position['height']
            );
            $svg .= sprintf(
                '<path d="M %d %d h %d a 8 8 0 0 1 8 8 v 26 h -%d v -34 a 8 8 0 0 1 8 -8 z" fill="#eaf0fb"/>',
                $x,
                $y,
                $cardWidth - 8,
                $cardWidth - 8
            );
            $svg .= sprintf(
                '<text x="%d" y="%d" fill="#17233b" font-size="15" font-weight="700">%s</text>',
                $x + 12,
                $y + 23,
                self::escapeSvg($class['name'])
            );

            $lineY = $y + 56;
            if ($class['superclass'] !== null) {
                $svg .= sprintf(
                    '<text x="%d" y="%d" fill="#667795" font-size="11">extends %s</text>',
                    $x + 12,
                    $lineY,
                    self::escapeSvg($class['superclass'])
                );
                $lineY += 20;
            }
            foreach ($class['attributes'] as $attribute) {
                $prefix = $attribute['visibility'] === 'public' ? '+' : ($attribute['visibility'] === 'protected' ? '#' : '-');
                $type = ($attribute['nullable'] ? '?' : '') . $attribute['type'];
                $svg .= sprintf(
                    '<text x="%d" y="%d" fill="#35445f" font-size="11">%s %s: %s</text>',
                    $x + 12,
                    $lineY,
                    $prefix,
                    self::escapeSvg($attribute['name']),
                    self::escapeSvg($type)
                );
                $lineY += 21;
            }
            foreach ($class['operations'] as $operation) {
                $parameters = [];
                foreach ($operation['parameters'] as $parameter) {
                    $parameters[] = ($parameter['nullable'] ? '?' : '') . $parameter['type'] . ' $' . $parameter['name'];
                }
                $prefix = $operation['visibility'] === 'public' ? '+' : ($operation['visibility'] === 'protected' ? '#' : '-');
                $static = $operation['static'] ? ' static' : '';
                $returnType = ($operation['returnNullable'] ? '?' : '') . $operation['returnType'];
                $svg .= sprintf(
                    '<text x="%d" y="%d" fill="#35445f" font-size="11">%s%s %s(%s): %s</text>',
                    $x + 12,
                    $lineY,
                    $prefix,
                    $static,
                    self::escapeSvg($operation['name']),
                    self::escapeSvg(implode(', ', $parameters)),
                    self::escapeSvg($returnType)
                );
                $lineY += 21;
            }
        }

        return $svg . '</svg>';
    }

    public static function renderStateDiagramSvg(): string
    {
        $machines = self::toArray()['stateMachineDiagrams'];
        $maxStates = 1;
        foreach ($machines as $machine) {
            $maxStates = max($maxStates, count($machine['states']));
        }
        $width = max(360, 80 + $maxStates * 185);
        $height = 70;
        foreach ($machines as $machine) {
            $height += 145 + max(1, count($machine['transitions'])) * 25;
        }

        $svg = self::svgStart($width, max(140, $height), 'State machine diagram');
        $svg .= '<defs><marker id="state-arrow" markerWidth="8" markerHeight="8" refX="7" refY="4" orient="auto"><path d="M0,0 L8,4 L0,8 z" fill="#55708f"/></marker></defs>';
        $top = 30;

        if ($machines === []) {
            return $svg . '<text x="24" y="65" fill="#667795" font-size="14">Model ini tidak memiliki state machine.</text></svg>';
        }

        foreach ($machines as $machine) {
            $states = $machine['states'];
            $statePositions = [];
            $stateY = $top + 52;
            $svg .= sprintf(
                '<text x="24" y="%d" fill="#17233b" font-size="16" font-weight="700">%s — %s</text>',
                $top + 22,
                self::escapeSvg($machine['name']),
                self::escapeSvg($machine['class'])
            );

            foreach ($states as $index => $state) {
                $x = 48 + $index * 185;
                $statePositions[strtolower($state)] = $x;
            }

            $initialX = $statePositions[strtolower($machine['initialState'])];
            $svg .= sprintf(
                '<path d="M 20 %d L %d %d" fill="none" stroke="#55708f" stroke-width="1.5" marker-end="url(#state-arrow)"/>',
                $stateY + 24,
                $initialX,
                $stateY + 24
            );

            foreach ($machine['transitions'] as $index => $transition) {
                $fromX = $statePositions[strtolower($transition['from'])];
                $toX = $statePositions[strtolower($transition['to'])];
                $routeY = $stateY + 72 + $index * 23;
                $svg .= sprintf(
                    '<path d="M %d %d C %d %d, %d %d, %d %d" fill="none" stroke="#55708f" stroke-width="1.4" marker-end="url(#state-arrow)"/>',
                    $fromX + 70,
                    $stateY + 48,
                    $fromX + 70,
                    $routeY,
                    $toX + 70,
                    $routeY,
                    $toX + 70,
                    $stateY + 48
                );
                $svg .= sprintf(
                    '<text x="%.1f" y="%d" text-anchor="middle" fill="#364663" font-size="11" paint-order="stroke" stroke="#fff" stroke-width="4">%s</text>',
                    ($fromX + $toX) / 2 + 70,
                    $routeY - 3,
                    self::escapeSvg($transition['event'])
                );
            }

            foreach ($states as $state) {
                $x = $statePositions[strtolower($state)];
                $isInitial = strcasecmp($state, $machine['initialState']) === 0;
                $fill = $isInitial ? '#fff3d6' : '#eef4ff';
                $stroke = $isInitial ? '#d4a84e' : '#8193b2';
                $svg .= sprintf(
                    '<rect x="%d" y="%d" width="140" height="48" rx="24" fill="%s" stroke="%s" stroke-width="1.5"/>',
                    $x,
                    $stateY,
                    $fill,
                    $stroke
                );
                $svg .= sprintf(
                    '<text x="%d" y="%d" text-anchor="middle" fill="#263752" font-size="12" font-weight="700">%s</text>',
                    $x + 70,
                    $stateY + 29,
                    self::escapeSvg($state)
                );
            }

            $top += 145 + max(1, count($machine['transitions'])) * 25;
        }

        return $svg . '</svg>';
    }

    public static function writeDiagrams(?string $directory = null): array
    {
        $directory ??= __DIR__;
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new \RuntimeException(sprintf('Could not create diagram output directory: %s', $directory));
        }

        $diagrams = [
            'class-diagram.svg' => self::renderClassDiagramSvg(),
            'state-diagram.svg' => self::renderStateDiagramSvg(),
        ];
        $paths = [];
        foreach ($diagrams as $filename => $svg) {
            $path = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $filename;
            if (file_put_contents($path, $svg, LOCK_EX) !== strlen($svg)) {
                throw new \RuntimeException(sprintf('Could not write diagram file: %s', $path));
            }
            $paths[] = $path;
        }

        return $paths;
    }

    private static function svgStart(int $width, int $height, string $title): string
    {
        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" role="img" aria-label="%s"><title>%s</title><rect width="100%%" height="100%%" fill="#ffffff"/>',
            $width,
            $height,
            $width,
            $height,
            self::escapeSvg($title),
            self::escapeSvg($title)
        );
    }

    private static function escapeSvg(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}

$scriptPath = $_SERVER['SCRIPT_FILENAME'] ?? '';
if (PHP_SAPI === 'cli' && $scriptPath !== '' && realpath($scriptPath) === __FILE__) {
    try {
        $paths = ModelVisualization::writeDiagrams();
        fwrite(\STDOUT, sprintf("Generated diagrams:%s- %s%s- %s%s", PHP_EOL, $paths[0], PHP_EOL, $paths[1], PHP_EOL));
    } catch (\Throwable $exception) {
        fwrite(\STDERR, 'Error: ' . $exception->getMessage() . PHP_EOL);
        exit(1);
    }
}
PHP;

        return str_replace(
            ['__NAMESPACE__', '__DATA__'],
            [$model->namespace, $exportedData],
            $template
        ) . PHP_EOL;
    }

    private function generateEnum(Model $model, EnumModel $type): string
    {
        $lines = [
            '<?php',
            '',
            'declare(strict_types=1);',
            '',
            'namespace ' . $model->namespace . ';',
            '',
            'enum ' . $type->name . ': string',
            '{',
            '    public const XT_UML_DOMAIN = ' . var_export($model->domain, true) . ';',
            '',
        ];

        foreach ($type->cases as $case) {
            $lines[] = sprintf('    case %s = %s;', $case->name, var_export($case->value, true));
        }

        $lines[] = '}';

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function generateClass(Model $model, ClassModel $class): string
    {
        $declaration = 'class ' . $class->name;
        if ($class->superclass !== null) {
            $declaration .= ' extends ' . $class->superclass;
        }

        $lines = [
            '<?php',
            '',
            'declare(strict_types=1);',
            '',
            'namespace ' . $model->namespace . ';',
            '',
            $declaration,
            '{',
            '    public const XT_UML_DOMAIN = ' . var_export($model->domain, true) . ';',
        ];

        foreach ($class->attributes as $attribute) {
            $lines[] = '';
            $lines[] = '    ' . $this->generateProperty($attribute);
        }

        foreach ($class->operations as $operation) {
            $lines[] = '';
            array_push($lines, ...$this->generateOperation($operation));
        }

        $lines[] = '}';

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function generateAssociation(Model $model, AssociationModel $association): string
    {
        $lines = [
            '<?php',
            '',
            'declare(strict_types=1);',
            '',
            'namespace ' . $model->namespace . ';',
            '',
            'class ' . $association->name . 'Association',
            '{',
            '    public const XT_UML_DOMAIN = ' . var_export($model->domain, true) . ';',
            '    public const RELATIONSHIP_ID = ' . var_export($association->relationshipId, true) . ';',
        ];

        $multiplicities = [];
        foreach ($association->participants as $participant) {
            $multiplicities[$participant->role] = $participant->multiplicity;
        }
        $lines[] = '    public const PARTICIPANT_MULTIPLICITY = ' . var_export($multiplicities, true) . ';';

        foreach ($association->participants as $participant) {
            $lines[] = '';
            $lines[] = '    ' . $this->generateParticipantProperty($participant);
        }

        $lines[] = '}';

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    private function generateProperty(AttributeModel $attribute): string
    {
        $type = $this->formatType($attribute->type, $attribute->nullable);
        $property = sprintf('%s %s $%s', $attribute->visibility, $type, $attribute->name);
        if ($attribute->nullable) {
            $property .= ' = null';
        }

        return $property . ';';
    }

    /**
     * @return list<string>
     */
    private function generateOperation(OperationModel $operation): array
    {
        $parameters = array_map(
            fn(ParameterModel $parameter): string => $this->formatType(
                $parameter->type,
                $parameter->nullable
            ) . ' $' . $parameter->name,
            $operation->parameters
        );
        $returnType = $this->formatType($operation->returnType, $operation->returnNullable);
        $static = $operation->static ? ' static' : '';

        return [
            sprintf(
                '    %s%s function %s(%s): %s',
                $operation->visibility,
                $static,
                $operation->name,
                implode(', ', $parameters),
                $returnType
            ),
            '    {',
            "        throw new \\LogicException('Operation body is not included in the JSON model.');",
            '    }',
        ];
    }

    private function generateParticipantProperty(AssociationParticipantModel $participant): string
    {
        return sprintf('public %s $%s;', $participant->className, $participant->role);
    }

    private function formatType(string $type, bool $nullable): string
    {
        if ($nullable && $type !== 'mixed' && $type !== 'void') {
            return '?' . $type;
        }

        return $type;
    }

    private function filePath(string $namespacePath, string $className): string
    {
        return $namespacePath . DIRECTORY_SEPARATOR . $className . '.php';
    }
}
