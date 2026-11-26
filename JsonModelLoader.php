<?php

declare(strict_types=1);

namespace XtUmlCompiler\Input;

use JsonException;
use stdClass;
use XtUmlCompiler\Diagnostic\CompilerException;
use XtUmlCompiler\Model\AssociationModel;
use XtUmlCompiler\Model\AssociationParticipantModel;
use XtUmlCompiler\Model\AttributeModel;
use XtUmlCompiler\Model\ClassModel;
use XtUmlCompiler\Model\DiagramSetModel;
use XtUmlCompiler\Model\EnumCaseModel;
use XtUmlCompiler\Model\EnumModel;
use XtUmlCompiler\Model\Model;
use XtUmlCompiler\Model\OperationModel;
use XtUmlCompiler\Model\ParameterModel;
use XtUmlCompiler\Model\StateMachineModel;
use XtUmlCompiler\Model\StateTransitionModel;

final class JsonModelLoader
{
    public function load(string $path): Model
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new CompilerException(sprintf('Input file is not readable: %s', $path));
        }

        $json = file_get_contents($path);
        if ($json === false) {
            throw new CompilerException(sprintf('Could not read input file: %s', $path));
        }

        return $this->parse($json, $path);
    }

    public function loadFromJson(string $json): Model
    {
        return $this->parse($json, 'JSON input');
    }

    private function parse(string $json, string $source): Model
    {
        try {
            $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new CompilerException(
                sprintf('Invalid JSON in %s: %s', $source, $exception->getMessage()),
                0,
                $exception
            );
        }

        if (!$data instanceof stdClass) {
            throw new CompilerException('Model root must be a JSON object.');
        }

        $this->assertAllowedKeys(
            $data,
            ['domain', 'namespace', 'types', 'classes', 'associations', 'stateMachines', 'diagrams'],
            'model'
        );
        $namespace = $this->requiredString($data, 'namespace', 'model');
        $domain = property_exists($data, 'domain')
            ? $this->requiredString($data, 'domain', 'model')
            : basename(str_replace('\\', '/', $namespace));
        $types = $this->loadTypes($this->optionalArray($data, 'types', 'model'));
        $classes = $this->loadClasses($this->requiredArray($data, 'classes', 'model'));
        $associations = $this->loadAssociations($this->optionalArray($data, 'associations', 'model'));
        $stateMachines = $this->loadStateMachines($this->optionalArray($data, 'stateMachines', 'model'));
        $diagrams = $this->loadDiagrams($data->diagrams ?? null);

        return new Model($domain, $namespace, $classes, $types, $associations, $stateMachines, $diagrams);
    }

    /**
     * @param list<mixed> $definitions
     * @return list<EnumModel>
     */
    private function loadTypes(array $definitions): array
    {
        $types = [];
        foreach ($definitions as $index => $definition) {
            $path = sprintf('model.types[%d]', $index);
            $definition = $this->requireObject($definition, $path);
            $this->assertAllowedKeys($definition, ['name', 'kind', 'cases'], $path);
            $name = $this->requiredString($definition, 'name', $path);
            $kind = $this->requiredString($definition, 'kind', $path);
            if ($kind !== 'enum') {
                throw new CompilerException(sprintf(
                    '%s.kind "%s" is unsupported. Only "enum" is currently supported.',
                    $path,
                    $kind
                ));
            }

            $cases = [];
            foreach ($this->requiredArray($definition, 'cases', $path) as $caseIndex => $caseData) {
                $casePath = sprintf('%s.cases[%d]', $path, $caseIndex);
                $caseData = $this->requireObject($caseData, $casePath);
                $this->assertAllowedKeys($caseData, ['name', 'value'], $casePath);
                $cases[] = new EnumCaseModel(
                    $this->requiredString($caseData, 'name', $casePath),
                    $this->requiredString($caseData, 'value', $casePath)
                );
            }

            $types[] = new EnumModel($name, $cases);
        }

        return $types;
    }

    /**
     * @param list<mixed> $definitions
     * @return list<ClassModel>
     */
    private function loadClasses(array $definitions): array
    {
        $classes = [];
        foreach ($definitions as $index => $definition) {
            $path = sprintf('model.classes[%d]', $index);
            $definition = $this->requireObject($definition, $path);
            $this->assertAllowedKeys(
                $definition,
                ['name', 'superclass', 'attributes', 'operations'],
                $path
            );
            $name = $this->requiredString($definition, 'name', $path);
            $superclass = null;
            if (property_exists($definition, 'superclass')) {
                $superclass = $this->requiredString($definition, 'superclass', $path);
            }

            $attributes = [];
            foreach ($this->optionalArray($definition, 'attributes', $path) as $attributeIndex => $attributeData) {
                $attributePath = sprintf('%s.attributes[%d]', $path, $attributeIndex);
                $attributeData = $this->requireObject($attributeData, $attributePath);
                $this->assertAllowedKeys(
                    $attributeData,
                    ['name', 'type', 'nullable', 'visibility'],
                    $attributePath
                );
                $attributes[] = new AttributeModel(
                    $this->requiredString($attributeData, 'name', $attributePath),
                    $this->requiredString($attributeData, 'type', $attributePath),
                    $this->optionalBoolean($attributeData, 'nullable', false, $attributePath),
                    $this->optionalString($attributeData, 'visibility', 'public', $attributePath)
                );
            }

            $operations = [];
            foreach ($this->optionalArray($definition, 'operations', $path) as $operationIndex => $operationData) {
                $operationPath = sprintf('%s.operations[%d]', $path, $operationIndex);
                $operationData = $this->requireObject($operationData, $operationPath);
                $this->assertAllowedKeys(
                    $operationData,
                    ['name', 'visibility', 'static', 'parameters', 'returnType', 'returnNullable'],
                    $operationPath
                );

                $parameters = [];
                foreach ($this->optionalArray($operationData, 'parameters', $operationPath) as $parameterIndex => $parameterData) {
                    $parameterPath = sprintf('%s.parameters[%d]', $operationPath, $parameterIndex);
                    $parameterData = $this->requireObject($parameterData, $parameterPath);
                    $this->assertAllowedKeys($parameterData, ['name', 'type', 'nullable'], $parameterPath);
                    $parameters[] = new ParameterModel(
                        $this->requiredString($parameterData, 'name', $parameterPath),
                        $this->requiredString($parameterData, 'type', $parameterPath),
                        $this->optionalBoolean($parameterData, 'nullable', false, $parameterPath)
                    );
                }

                $operations[] = new OperationModel(
                    $this->requiredString($operationData, 'name', $operationPath),
                    $this->optionalString($operationData, 'visibility', 'public', $operationPath),
                    $this->optionalBoolean($operationData, 'static', false, $operationPath),
                    $parameters,
                    $this->optionalString($operationData, 'returnType', 'void', $operationPath),
                    $this->optionalBoolean($operationData, 'returnNullable', false, $operationPath)
                );
            }

            $classes[] = new ClassModel($name, $superclass, $attributes, $operations);
        }

        return $classes;
    }

    /**
     * @param list<mixed> $definitions
     * @return list<AssociationModel>
     */
    private function loadAssociations(array $definitions): array
    {
        $associations = [];
        foreach ($definitions as $index => $definition) {
            $path = sprintf('model.associations[%d]', $index);
            $definition = $this->requireObject($definition, $path);
            $this->assertAllowedKeys($definition, ['name', 'relationshipId', 'participants'], $path);

            $participants = [];
            foreach ($this->requiredArray($definition, 'participants', $path) as $participantIndex => $participantData) {
                $participantPath = sprintf('%s.participants[%d]', $path, $participantIndex);
                $participantData = $this->requireObject($participantData, $participantPath);
                $this->assertAllowedKeys($participantData, ['class', 'role', 'multiplicity'], $participantPath);
                $participants[] = new AssociationParticipantModel(
                    $this->requiredString($participantData, 'class', $participantPath),
                    $this->requiredString($participantData, 'role', $participantPath),
                    $this->requiredString($participantData, 'multiplicity', $participantPath)
                );
            }

            $associations[] = new AssociationModel(
                $this->requiredString($definition, 'name', $path),
                $this->requiredString($definition, 'relationshipId', $path),
                $participants
            );
        }

        return $associations;
    }

    /**
     * @param list<mixed> $definitions
     * @return list<StateMachineModel>
     */
    private function loadStateMachines(array $definitions): array
    {
        $stateMachines = [];
        foreach ($definitions as $index => $definition) {
            $path = sprintf('model.stateMachines[%d]', $index);
            $definition = $this->requireObject($definition, $path);
            $this->assertAllowedKeys(
                $definition,
                ['name', 'class', 'initialState', 'states', 'transitions'],
                $path
            );
            $states = [];
            foreach ($this->requiredArray($definition, 'states', $path) as $stateIndex => $state) {
                if (!is_string($state) || $state === '') {
                    throw new CompilerException(sprintf('%s.states[%d] must be a non-empty string.', $path, $stateIndex));
                }
                $states[] = $state;
            }

            $transitions = [];
            foreach ($this->requiredArray($definition, 'transitions', $path) as $transitionIndex => $transitionData) {
                $transitionPath = sprintf('%s.transitions[%d]', $path, $transitionIndex);
                $transitionData = $this->requireObject($transitionData, $transitionPath);
                $this->assertAllowedKeys($transitionData, ['from', 'to', 'event'], $transitionPath);
                $transitions[] = new StateTransitionModel(
                    $this->requiredString($transitionData, 'from', $transitionPath),
                    $this->requiredString($transitionData, 'to', $transitionPath),
                    $this->requiredString($transitionData, 'event', $transitionPath)
                );
            }

            $stateMachines[] = new StateMachineModel(
                $this->requiredString($definition, 'name', $path),
                $this->requiredString($definition, 'class', $path),
                $this->requiredString($definition, 'initialState', $path),
                $states,
                $transitions
            );
        }

        return $stateMachines;
    }

    private function loadDiagrams(mixed $definition): DiagramSetModel
    {
        if ($definition === null) {
            return new DiagramSetModel([], [], [], []);
        }

        $path = 'model.diagrams';
        $definition = $this->requireObject($definition, $path);
        $this->assertAllowedKeys(
            $definition,
            ['useCases', 'activities', 'interactions', 'interactionOverviews'],
            $path
        );

        $useCases = [];
        foreach ($this->optionalArray($definition, 'useCases', $path) as $index => $useCaseData) {
            $useCasePath = sprintf('%s.useCases[%d]', $path, $index);
            $useCaseData = $this->requireObject($useCaseData, $useCasePath);
            $this->assertAllowedKeys($useCaseData, ['name', 'actor'], $useCasePath);
            $useCases[] = [
                'name' => $this->requiredString($useCaseData, 'name', $useCasePath),
                'actor' => $this->requiredString($useCaseData, 'actor', $useCasePath),
            ];
        }

        $activities = [];
        foreach ($this->optionalArray($definition, 'activities', $path) as $index => $activityData) {
            $activityPath = sprintf('%s.activities[%d]', $path, $index);
            $activityData = $this->requireObject($activityData, $activityPath);
            $this->assertAllowedKeys($activityData, ['name', 'initial', 'nodes', 'transitions'], $activityPath);
            $nodes = [];
            foreach ($this->requiredArray($activityData, 'nodes', $activityPath) as $nodeIndex => $nodeData) {
                $nodePath = sprintf('%s.nodes[%d]', $activityPath, $nodeIndex);
                $nodeData = $this->requireObject($nodeData, $nodePath);
                $this->assertAllowedKeys($nodeData, ['name', 'type'], $nodePath);
                $nodes[] = [
                    'name' => $this->requiredString($nodeData, 'name', $nodePath),
                    'type' => $this->requiredString($nodeData, 'type', $nodePath),
                ];
            }
            $activities[] = [
                'name' => $this->requiredString($activityData, 'name', $activityPath),
                'initial' => $this->requiredString($activityData, 'initial', $activityPath),
                'nodes' => $nodes,
                'transitions' => $this->loadDiagramTransitions($activityData, $activityPath),
            ];
        }

        $interactions = [];
        foreach ($this->optionalArray($definition, 'interactions', $path) as $index => $interactionData) {
            $interactionPath = sprintf('%s.interactions[%d]', $path, $index);
            $interactionData = $this->requireObject($interactionData, $interactionPath);
            $this->assertAllowedKeys($interactionData, ['name', 'participants', 'messages'], $interactionPath);
            $participants = $this->requiredArray($interactionData, 'participants', $interactionPath);
            foreach ($participants as $participantIndex => $participant) {
                if (!is_string($participant) || $participant === '') {
                    throw new CompilerException(sprintf(
                        '%s.participants[%d] must be a non-empty string.',
                        $interactionPath,
                        $participantIndex
                    ));
                }
            }
            $messages = [];
            foreach ($this->requiredArray($interactionData, 'messages', $interactionPath) as $messageIndex => $messageData) {
                $messagePath = sprintf('%s.messages[%d]', $interactionPath, $messageIndex);
                $messageData = $this->requireObject($messageData, $messagePath);
                $this->assertAllowedKeys($messageData, ['from', 'to', 'message'], $messagePath);
                $messages[] = [
                    'from' => $this->requiredString($messageData, 'from', $messagePath),
                    'to' => $this->requiredString($messageData, 'to', $messagePath),
                    'message' => $this->requiredString($messageData, 'message', $messagePath),
                ];
            }
            $interactions[] = [
                'name' => $this->requiredString($interactionData, 'name', $interactionPath),
                'participants' => $participants,
                'messages' => $messages,
            ];
        }

        $interactionOverviews = [];
        foreach ($this->optionalArray($definition, 'interactionOverviews', $path) as $index => $overviewData) {
            $overviewPath = sprintf('%s.interactionOverviews[%d]', $path, $index);
            $overviewData = $this->requireObject($overviewData, $overviewPath);
            $this->assertAllowedKeys($overviewData, ['name', 'initial', 'nodes', 'transitions'], $overviewPath);
            $nodes = [];
            foreach ($this->requiredArray($overviewData, 'nodes', $overviewPath) as $nodeIndex => $nodeData) {
                $nodePath = sprintf('%s.nodes[%d]', $overviewPath, $nodeIndex);
                $nodeData = $this->requireObject($nodeData, $nodePath);
                $this->assertAllowedKeys($nodeData, ['name', 'type', 'interaction'], $nodePath);
                $node = [
                    'name' => $this->requiredString($nodeData, 'name', $nodePath),
                    'type' => $this->requiredString($nodeData, 'type', $nodePath),
                    'interaction' => null,
                ];
                if (property_exists($nodeData, 'interaction')) {
                    $node['interaction'] = $this->requiredString($nodeData, 'interaction', $nodePath);
                }
                $nodes[] = $node;
            }
            $interactionOverviews[] = [
                'name' => $this->requiredString($overviewData, 'name', $overviewPath),
                'initial' => $this->requiredString($overviewData, 'initial', $overviewPath),
                'nodes' => $nodes,
                'transitions' => $this->loadDiagramTransitions($overviewData, $overviewPath),
            ];
        }

        return new DiagramSetModel($useCases, $activities, $interactions, $interactionOverviews);
    }

    /**
     * @return list<array{from: string, to: string, label: string}>
     */
    private function loadDiagramTransitions(stdClass $definition, string $path): array
    {
        $transitions = [];
        foreach ($this->requiredArray($definition, 'transitions', $path) as $index => $transitionData) {
            $transitionPath = sprintf('%s.transitions[%d]', $path, $index);
            $transitionData = $this->requireObject($transitionData, $transitionPath);
            $this->assertAllowedKeys($transitionData, ['from', 'to', 'label'], $transitionPath);
            $transitions[] = [
                'from' => $this->requiredString($transitionData, 'from', $transitionPath),
                'to' => $this->requiredString($transitionData, 'to', $transitionPath),
                'label' => $this->optionalString($transitionData, 'label', '', $transitionPath),
            ];
        }

        return $transitions;
    }

    private function requireObject(mixed $value, string $path): stdClass
    {
        if (!$value instanceof stdClass) {
            throw new CompilerException(sprintf('%s must be a JSON object.', $path));
        }

        return $value;
    }

    private function requiredString(stdClass $data, string $key, string $path): string
    {
        if (!isset($data->{$key}) || !is_string($data->{$key}) || $data->{$key} === '') {
            throw new CompilerException(sprintf('%s.%s must be a non-empty string.', $path, $key));
        }

        return $data->{$key};
    }

    private function optionalString(stdClass $data, string $key, string $default, string $path): string
    {
        if (!property_exists($data, $key)) {
            return $default;
        }

        return $this->requiredString($data, $key, $path);
    }

    private function optionalBoolean(stdClass $data, string $key, bool $default, string $path): bool
    {
        if (!property_exists($data, $key)) {
            return $default;
        }
        if (!is_bool($data->{$key})) {
            throw new CompilerException(sprintf('%s.%s must be a boolean.', $path, $key));
        }

        return $data->{$key};
    }

    /**
     * @return list<mixed>
     */
    private function requiredArray(stdClass $data, string $key, string $path): array
    {
        if (!property_exists($data, $key) || !is_array($data->{$key})) {
            throw new CompilerException(sprintf('%s.%s must be an array.', $path, $key));
        }

        return $data->{$key};
    }

    /**
     * @return list<mixed>
     */
    private function optionalArray(stdClass $data, string $key, string $path): array
    {
        if (!property_exists($data, $key)) {
            return [];
        }

        return $this->requiredArray($data, $key, $path);
    }

    /**
     * @param list<string> $allowedKeys
     */
    private function assertAllowedKeys(stdClass $data, array $allowedKeys, string $path): void
    {
        foreach (array_keys(get_object_vars($data)) as $key) {
            if (!in_array($key, $allowedKeys, true)) {
                throw new CompilerException(sprintf('%s contains unsupported field "%s".', $path, $key));
            }
        }
    }
}
