<?php

declare(strict_types=1);

namespace XtUmlCompiler\Validation;

use XtUmlCompiler\Diagnostic\CompilerException;
use XtUmlCompiler\Model\AssociationModel;
use XtUmlCompiler\Model\ClassModel;
use XtUmlCompiler\Model\DiagramSetModel;
use XtUmlCompiler\Model\EnumModel;
use XtUmlCompiler\Model\Model;
use XtUmlCompiler\Model\OperationModel;
use XtUmlCompiler\Model\StateMachineModel;

final class ModelValidator
{
    private const PROPERTY_TYPES = ['int', 'float', 'string', 'bool', 'array', 'object', 'mixed'];

    private const RETURN_TYPES = ['int', 'float', 'string', 'bool', 'array', 'object', 'mixed', 'void'];

    private const VISIBILITIES = ['public', 'protected', 'private'];

    private const MULTIPLICITIES = ['1', '0..1', '0..*', '1..*'];

    private const RESERVED_IDENTIFIERS = [
        '__halt_compiler', 'abstract', 'and', 'array', 'as', 'break', 'callable', 'case',
        'catch', 'class', 'clone', 'const', 'continue', 'declare', 'default', 'die', 'do',
        'echo', 'else', 'elseif', 'empty', 'enddeclare', 'endfor', 'endforeach', 'endif',
        'endswitch', 'endwhile', 'enum', 'eval', 'exit', 'extends', 'final', 'finally',
        'fn', 'for', 'foreach', 'function', 'global', 'goto', 'if', 'implements', 'include',
        'include_once', 'instanceof', 'insteadof', 'interface', 'isset', 'list', 'match',
        'namespace', 'new', 'or', 'print', 'private', 'protected', 'public', 'readonly',
        'require', 'require_once', 'return', 'static', 'switch', 'throw', 'trait', 'try',
        'unset', 'use', 'var', 'while', 'xor', 'yield', 'true', 'false', 'null', 'self',
        'parent', 'int', 'float', 'bool', 'string', 'void', 'iterable', 'object', 'mixed',
        'never', 'resource',
    ];

    public function validate(Model $model): void
    {
        $this->validateIdentifier($model->domain, 'domain name');
        $this->validateNamespace($model->namespace);

        $classMap = [];
        $symbolMap = [];
        $this->registerSymbol($symbolMap, 'modelvisualization', 'ModelVisualization');
        foreach ($model->classes as $class) {
            if (!$class instanceof ClassModel) {
                throw new CompilerException('Model contains an invalid class definition.');
            }

            $this->validateIdentifier($class->name, 'class name');
            $key = strtolower($class->name);
            $this->registerSymbol($symbolMap, $key, $class->name);
            $classMap[$key] = $class;
        }

        $enumMap = [];
        foreach ($model->types as $type) {
            if (!$type instanceof EnumModel) {
                throw new CompilerException('Model contains an invalid data type definition.');
            }

            $this->validateIdentifier($type->name, 'data type name');
            $key = strtolower($type->name);
            $this->registerSymbol($symbolMap, $key, $type->name);
            $enumMap[$key] = $type;
            $this->validateEnum($type);
        }

        $associationNames = [];
        $relationshipIds = [];
        foreach ($model->associations as $association) {
            if (!$association instanceof AssociationModel) {
                throw new CompilerException('Model contains an invalid association definition.');
            }

            $this->validateIdentifier($association->name, 'association name');
            $generatedName = $association->name . 'Association';
            $this->validateIdentifier($generatedName, 'generated association class name');
            $generatedKey = strtolower($generatedName);
            $this->registerSymbol($symbolMap, $generatedKey, $generatedName);

            $associationKey = strtolower($association->name);
            if (isset($associationNames[$associationKey])) {
                throw new CompilerException(sprintf('Duplicate association name "%s".', $association->name));
            }
            $associationNames[$associationKey] = true;

            if (preg_match('/^R[1-9][0-9]*$/D', $association->relationshipId) !== 1) {
                throw new CompilerException(sprintf(
                    'Invalid relationshipId "%s" for association "%s"; expected an ID such as R1.',
                    $association->relationshipId,
                    $association->name
                ));
            }
            if (isset($relationshipIds[$association->relationshipId])) {
                throw new CompilerException(sprintf(
                    'Duplicate relationshipId "%s".',
                    $association->relationshipId
                ));
            }
            $relationshipIds[$association->relationshipId] = true;
        }

        foreach ($model->classes as $class) {
            $this->validateClass($class, $classMap, $enumMap);
        }
        $this->validateInheritance($classMap);

        foreach ($model->associations as $association) {
            $this->validateAssociation($association, $classMap);
        }

        $stateMachineNames = [];
        foreach ($model->stateMachines as $stateMachine) {
            if (!$stateMachine instanceof StateMachineModel) {
                throw new CompilerException('Model contains an invalid state machine definition.');
            }
            $this->validateIdentifier($stateMachine->name, 'state machine name');
            $nameKey = strtolower($stateMachine->name);
            if (isset($stateMachineNames[$nameKey])) {
                throw new CompilerException(sprintf('Duplicate state machine name "%s".', $stateMachine->name));
            }
            $this->registerSymbol($symbolMap, $nameKey, $stateMachine->name);
            $stateMachineNames[$nameKey] = true;

            $classKey = strtolower($stateMachine->className);
            if (!isset($classMap[$classKey])) {
                throw new CompilerException(sprintf(
                    'Class "%s" for state machine "%s" does not exist.',
                    $stateMachine->className,
                    $stateMachine->name
                ));
            }

            $states = [];
            foreach ($stateMachine->states as $state) {
                $this->validateIdentifier($state, sprintf('state in state machine "%s"', $stateMachine->name));
                $stateKey = strtolower($state);
                if (isset($states[$stateKey])) {
                    throw new CompilerException(sprintf(
                        'Duplicate state "%s" in state machine "%s".',
                        $state,
                        $stateMachine->name
                    ));
                }
                $states[$stateKey] = true;
            }
            if (!isset($states[strtolower($stateMachine->initialState)])) {
                throw new CompilerException(sprintf(
                    'Initial state "%s" in state machine "%s" is not defined.',
                    $stateMachine->initialState,
                    $stateMachine->name
                ));
            }
            $transitionKeys = [];
            foreach ($stateMachine->transitions as $transition) {
                if (!isset($states[strtolower($transition->from)]) || !isset($states[strtolower($transition->to)])) {
                    throw new CompilerException(sprintf(
                        'Transition "%s" to "%s" in state machine "%s" references an undefined state.',
                        $transition->from,
                        $transition->to,
                        $stateMachine->name
                    ));
                }
                $this->validateIdentifier(
                    $transition->event,
                    sprintf('transition event in state machine "%s"', $stateMachine->name)
                );
                $transitionKey = strtolower($transition->from) . "\0" . $transition->event;
                if (isset($transitionKeys[$transitionKey])) {
                    throw new CompilerException(sprintf(
                        'Ambiguous event "%s" from state "%s" in state machine "%s".',
                        $transition->event,
                        $transition->from,
                        $stateMachine->name
                    ));
                }
                $transitionKeys[$transitionKey] = true;
            }
        }

        $this->validateDiagrams($model->diagrams);
    }

    private function validateDiagrams(DiagramSetModel $diagrams): void
    {
        $useCaseNames = [];
        foreach ($diagrams->useCases as $useCase) {
            $name = $useCase['name'];
            $key = strtolower($name);
            if (isset($useCaseNames[$key])) {
                throw new CompilerException(sprintf('Duplicate use case name "%s".', $name));
            }
            $useCaseNames[$key] = true;
        }

        $activityNames = [];
        foreach ($diagrams->activities as $activity) {
            $name = $activity['name'];
            $key = strtolower($name);
            if (isset($activityNames[$key])) {
                throw new CompilerException(sprintf('Duplicate activity diagram name "%s".', $name));
            }
            $activityNames[$key] = true;
            $this->validateFlow(
                $activity['name'],
                $activity['initial'],
                $activity['nodes'],
                $activity['transitions'],
                ['initial', 'action', 'decision', 'merge', 'final']
            );
        }

        $interactionNames = [];
        foreach ($diagrams->interactions as $interaction) {
            $name = $interaction['name'];
            $key = strtolower($name);
            if (isset($interactionNames[$key])) {
                throw new CompilerException(sprintf('Duplicate interaction name "%s".', $name));
            }
            $interactionNames[$key] = true;
            $participantMap = [];
            foreach ($interaction['participants'] as $participant) {
                $participantKey = strtolower($participant);
                if (isset($participantMap[$participantKey])) {
                    throw new CompilerException(sprintf(
                        'Duplicate participant "%s" in interaction "%s".',
                        $participant,
                        $name
                    ));
                }
                $participantMap[$participantKey] = true;
            }
            if (count($participantMap) < 2) {
                throw new CompilerException(sprintf(
                    'Interaction "%s" must have at least two participants.',
                    $name
                ));
            }
            foreach ($interaction['messages'] as $message) {
                if (!isset($participantMap[strtolower($message['from'])])
                    || !isset($participantMap[strtolower($message['to'])])) {
                    throw new CompilerException(sprintf(
                        'Message in interaction "%s" references an unknown participant.',
                        $name
                    ));
                }
            }
        }

        $overviewNames = [];
        foreach ($diagrams->interactionOverviews as $overview) {
            $name = $overview['name'];
            $key = strtolower($name);
            if (isset($overviewNames[$key])) {
                throw new CompilerException(sprintf('Duplicate interaction overview name "%s".', $name));
            }
            $overviewNames[$key] = true;
            $this->validateFlow(
                $overview['name'],
                $overview['initial'],
                $overview['nodes'],
                $overview['transitions'],
                ['initial', 'interaction', 'decision', 'merge', 'activityFinal']
            );
            foreach ($overview['nodes'] as $node) {
                if ($node['type'] === 'interaction'
                    && ($node['interaction'] === null
                        || !isset($interactionNames[strtolower($node['interaction'])]))) {
                    throw new CompilerException(sprintf(
                        'Interaction overview "%s" references an unknown interaction.',
                        $name
                    ));
                }
            }
        }
    }

    /**
     * @param list<array{name: string, type: string}>|list<array{name: string, type: string, interaction: ?string}> $nodes
     * @param list<array{from: string, to: string, label: string}> $transitions
     * @param list<string> $allowedNodeTypes
     */
    private function validateFlow(
        string $name,
        string $initial,
        array $nodes,
        array $transitions,
        array $allowedNodeTypes
    ): void {
        $nodeMap = [];
        $initialCount = 0;
        foreach ($nodes as $node) {
            $nodeKey = strtolower($node['name']);
            if (isset($nodeMap[$nodeKey])) {
                throw new CompilerException(sprintf(
                    'Duplicate node "%s" in diagram "%s".',
                    $node['name'],
                    $name
                ));
            }
            if (!in_array($node['type'], $allowedNodeTypes, true)) {
                throw new CompilerException(sprintf(
                    'Unsupported node type "%s" in diagram "%s".',
                    $node['type'],
                    $name
                ));
            }
            if ($node['type'] === 'initial') {
                $initialCount++;
            }
            $nodeMap[$nodeKey] = true;
        }
        if (!isset($nodeMap[strtolower($initial)])) {
            throw new CompilerException(sprintf('Initial node "%s" in diagram "%s" is not defined.', $initial, $name));
        }
        if ($initialCount !== 1) {
            throw new CompilerException(sprintf('Diagram "%s" must define exactly one initial node.', $name));
        }
        foreach ($nodes as $node) {
            if (strtolower($node['name']) === strtolower($initial) && $node['type'] !== 'initial') {
                throw new CompilerException(sprintf(
                    'Initial node "%s" in diagram "%s" must have type "initial".',
                    $initial,
                    $name
                ));
            }
        }
        foreach ($transitions as $transition) {
            if (!isset($nodeMap[strtolower($transition['from'])])
                || !isset($nodeMap[strtolower($transition['to'])])) {
                throw new CompilerException(sprintf(
                    'Transition in diagram "%s" references an undefined node.',
                    $name
                ));
            }
        }
    }

    /**
     * @param array<string, ClassModel> $classMap
     * @param array<string, EnumModel> $enumMap
     */
    private function validateClass(ClassModel $class, array $classMap, array $enumMap): void
    {
        if ($class->superclass !== null) {
            $this->validateIdentifier($class->superclass, sprintf('superclass of "%s"', $class->name));
            $superclassKey = strtolower($class->superclass);
            if (!isset($classMap[$superclassKey])) {
                throw new CompilerException(sprintf(
                    'Superclass "%s" of class "%s" does not exist.',
                    $class->superclass,
                    $class->name
                ));
            }
            if ($superclassKey === strtolower($class->name)) {
                throw new CompilerException(sprintf('Class "%s" cannot extend itself.', $class->name));
            }
        }

        $attributeNames = [];
        foreach ($class->attributes as $attribute) {
            $this->validateIdentifier(
                $attribute->name,
                sprintf('attribute name in class "%s"', $class->name)
            );
            $this->validateNotThis($attribute->name, 'attribute', $class->name);
            if (isset($attributeNames[$attribute->name])) {
                throw new CompilerException(sprintf(
                    'Duplicate attribute "%s" in class "%s".',
                    $attribute->name,
                    $class->name
                ));
            }
            $attributeNames[$attribute->name] = true;

            if (!in_array($attribute->visibility, self::VISIBILITIES, true)) {
                throw new CompilerException(sprintf(
                    'Invalid visibility "%s" for attribute "%s" in class "%s".',
                    $attribute->visibility,
                    $attribute->name,
                    $class->name
                ));
            }
            $this->validateType($attribute->type, self::PROPERTY_TYPES, $enumMap, sprintf(
                'attribute "%s" in class "%s"',
                $attribute->name,
                $class->name
            ));
        }

        $operationNames = [];
        foreach ($class->operations as $operation) {
            $this->validateOperation($operation, $class->name, $enumMap, $operationNames);
        }
    }

    /**
     * @param array<string, EnumModel> $enumMap
     * @param array<string, bool> $operationNames
     */
    private function validateOperation(
        OperationModel $operation,
        string $className,
        array $enumMap,
        array &$operationNames
    ): void {
        $this->validateIdentifier($operation->name, sprintf('operation name in class "%s"', $className));
        if (str_starts_with($operation->name, '__')) {
            throw new CompilerException(sprintf(
                'Operation "%s" in class "%s" uses a reserved PHP magic-method name.',
                $operation->name,
                $className
            ));
        }

        $operationKey = strtolower($operation->name);
        if (isset($operationNames[$operationKey])) {
            throw new CompilerException(sprintf(
                'Duplicate operation "%s" in class "%s".',
                $operation->name,
                $className
            ));
        }
        $operationNames[$operationKey] = true;

        if (!in_array($operation->visibility, self::VISIBILITIES, true)) {
            throw new CompilerException(sprintf(
                'Invalid visibility "%s" for operation "%s" in class "%s".',
                $operation->visibility,
                $operation->name,
                $className
            ));
        }

        $parameterNames = [];
        foreach ($operation->parameters as $parameter) {
            $this->validateIdentifier(
                $parameter->name,
                sprintf('parameter name in operation "%s"', $operation->name)
            );
            $this->validateNotThis($parameter->name, 'parameter', $operation->name);
            if (isset($parameterNames[$parameter->name])) {
                throw new CompilerException(sprintf(
                    'Duplicate parameter "%s" in operation "%s".',
                    $parameter->name,
                    $operation->name
                ));
            }
            $parameterNames[$parameter->name] = true;
            $this->validateType($parameter->type, self::PROPERTY_TYPES, $enumMap, sprintf(
                'parameter "%s" in operation "%s"',
                $parameter->name,
                $operation->name
            ));
        }

        $this->validateType(
            $operation->returnType,
            self::RETURN_TYPES,
            $enumMap,
            sprintf('return value of operation "%s"', $operation->name)
        );
        if ($operation->returnNullable && $operation->returnType === 'void') {
            throw new CompilerException(sprintf(
                'Operation "%s" cannot have a nullable void return type.',
                $operation->name
            ));
        }
    }

    private function validateEnum(EnumModel $type): void
    {
        if ($type->cases === []) {
            throw new CompilerException(sprintf('Enum "%s" must define at least one case.', $type->name));
        }

        $caseNames = [];
        $values = [];
        foreach ($type->cases as $case) {
            $this->validateIdentifier($case->name, sprintf('case name in enum "%s"', $type->name));
            $caseKey = strtolower($case->name);
            if (isset($caseNames[$caseKey])) {
                throw new CompilerException(sprintf(
                    'Duplicate case name "%s" in enum "%s".',
                    $case->name,
                    $type->name
                ));
            }
            $caseNames[$caseKey] = true;

            if (isset($values[$case->value])) {
                throw new CompilerException(sprintf(
                    'Duplicate backing value "%s" in enum "%s".',
                    $case->value,
                    $type->name
                ));
            }
            $values[$case->value] = true;
        }
    }

    /**
     * @param array<string, ClassModel> $classMap
     */
    private function validateAssociation(AssociationModel $association, array $classMap): void
    {
        if (count($association->participants) < 2) {
            throw new CompilerException(sprintf(
                'Association "%s" must have at least two participants.',
                $association->name
            ));
        }

        $roles = [];
        foreach ($association->participants as $participant) {
            $this->validateIdentifier(
                $participant->role,
                sprintf('participant role in association "%s"', $association->name)
            );
            $this->validateNotThis($participant->role, 'participant role', $association->name);
            $roleKey = strtolower($participant->role);
            if (isset($roles[$roleKey])) {
                throw new CompilerException(sprintf(
                    'Duplicate participant role "%s" in association "%s".',
                    $participant->role,
                    $association->name
                ));
            }
            $roles[$roleKey] = true;

            $this->validateIdentifier(
                $participant->className,
                sprintf('participant class in association "%s"', $association->name)
            );
            if (!isset($classMap[strtolower($participant->className)])) {
                throw new CompilerException(sprintf(
                    'Participant class "%s" in association "%s" does not exist.',
                    $participant->className,
                    $association->name
                ));
            }
            if (!in_array($participant->multiplicity, self::MULTIPLICITIES, true)) {
                throw new CompilerException(sprintf(
                    'Invalid multiplicity "%s" for role "%s" in association "%s".',
                    $participant->multiplicity,
                    $participant->role,
                    $association->name
                ));
            }
        }
    }

    /**
     * @param array<string, ClassModel> $classMap
     */
    private function validateInheritance(array $classMap): void
    {
        foreach ($classMap as $class) {
            $visited = [];
            $current = $class;
            while ($current->superclass !== null) {
                $key = strtolower($current->name);
                if (isset($visited[$key])) {
                    throw new CompilerException(sprintf(
                        'Inheritance cycle detected starting at class "%s".',
                        $class->name
                    ));
                }
                $visited[$key] = true;
                $current = $classMap[strtolower($current->superclass)];
            }
        }
    }

    /**
     * @param list<string> $allowedBuiltInTypes
     * @param array<string, EnumModel> $enumMap
     */
    private function validateType(string $type, array $allowedBuiltInTypes, array $enumMap, string $context): void
    {
        if (in_array($type, $allowedBuiltInTypes, true) || isset($enumMap[strtolower($type)])) {
            return;
        }

        throw new CompilerException(sprintf('Unsupported type "%s" for %s.', $type, $context));
    }

    /**
     * @param array<string, string> $symbols
     */
    private function registerSymbol(array &$symbols, string $key, string $name): void
    {
        if (isset($symbols[$key])) {
            throw new CompilerException(sprintf(
                'Generated PHP symbol "%s" conflicts with "%s".',
                $name,
                $symbols[$key]
            ));
        }
        $symbols[$key] = $name;
    }

    private function validateNamespace(string $namespace): void
    {
        $segments = explode('\\', $namespace);
        foreach ($segments as $segment) {
            $this->validateIdentifier($segment, 'namespace segment');
        }
    }

    private function validateNotThis(string $identifier, string $context, string $owner): void
    {
        if (strtolower($identifier) === 'this') {
            throw new CompilerException(sprintf(
                'Name "$this" is not allowed for %s in "%s".',
                $context,
                $owner
            ));
        }
    }

    private function validateIdentifier(string $identifier, string $context): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $identifier) !== 1) {
            throw new CompilerException(sprintf('Invalid %s "%s".', $context, $identifier));
        }

        if (in_array(strtolower($identifier), self::RESERVED_IDENTIFIERS, true)) {
            throw new CompilerException(sprintf('Reserved PHP keyword "%s" cannot be used as %s.', $identifier, $context));
        }
    }
}
