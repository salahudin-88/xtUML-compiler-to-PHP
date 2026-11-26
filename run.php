<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use XtUmlCompiler\Compiler;
use XtUmlCompiler\Diagnostic\CompilerException;
use XtUmlCompiler\Generation\PhpGenerator;
use XtUmlCompiler\Input\JsonModelLoader;
use XtUmlCompiler\Validation\ModelValidator;

$passed = 0;
$failed = 0;

$test = static function (string $name, callable $run) use (&$passed, &$failed): void {
    try {
        $run();
        $passed++;
        fwrite(STDOUT, "PASS: {$name}" . PHP_EOL);
    } catch (Throwable $exception) {
        $failed++;
        fwrite(STDERR, "FAIL: {$name} - {$exception->getMessage()}" . PHP_EOL);
    }
};

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$removeDirectory = null;
$removeDirectory = static function (string $directory) use (&$removeDirectory): void {
    if (!is_dir($directory)) {
        return;
    }

    foreach (scandir($directory) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $path = $directory . DIRECTORY_SEPARATOR . $entry;
        if (is_dir($path)) {
            $removeDirectory($path);
        } elseif (is_file($path)) {
            unlink($path);
        }
    }

    rmdir($directory);
};

$expectCompilerException = static function (callable $run, string $messageFragment): void {
    try {
        $run();
    } catch (CompilerException $exception) {
        if (!str_contains($exception->getMessage(), $messageFragment)) {
            throw new RuntimeException(sprintf(
                'Expected error containing "%s", got "%s".',
                $messageFragment,
                $exception->getMessage()
            ));
        }
        return;
    }

    throw new RuntimeException('Expected CompilerException was not thrown.');
};

$loader = new JsonModelLoader();
$validator = new ModelValidator();
$generator = new PhpGenerator();
$compiler = new Compiler($loader, $validator, $generator);
$examplePath = dirname(__DIR__) . '/examples/model.json';

$test('loads and validates the example model', static function () use ($loader, $validator, $assert, $examplePath): void {
    $model = $loader->load($examplePath);
    $validator->validate($model);

    $assert($model->domain === 'Perpustakaan', 'Model domain was not loaded.');
    $assert($model->namespace === 'Generated\\Perpustakaan', 'Model namespace was not loaded.');
    $assert(count($model->types) === 2, 'Expected book and loan status enums in the example model.');
    $assert(count($model->classes) === 7, 'Expected seven library classes in the example model.');
    $assert(count($model->associations) === 4, 'Expected library class associations, including a ternary association.');
    $assert(count($model->stateMachines) === 1, 'Expected the loan lifecycle state machine.');
    $assert($model->stateMachines[0]->initialState === 'Aktif', 'Initial loan state was not loaded.');
    $assert(count($model->diagrams->useCases) === 4, 'Expected library use case diagram examples.');
    $assert(count($model->diagrams->activities) === 1, 'Expected an activity diagram example.');
    $assert(count($model->diagrams->interactions) === 1, 'Expected sequence and communication example data.');
    $assert(count($model->diagrams->interactionOverviews) === 1, 'Expected an interaction overview example.');
});

$test('generates enum, inheritance, operation, and relationship source', static function () use ($loader, $validator, $generator, $assert, $examplePath): void {
    $model = $loader->load($examplePath);
    $validator->validate($model);
    $files = $generator->generate($model);
    $personPath = 'Generated' . DIRECTORY_SEPARATOR . 'Perpustakaan' . DIRECTORY_SEPARATOR . 'Orang.php';
    $memberPath = 'Generated' . DIRECTORY_SEPARATOR . 'Perpustakaan' . DIRECTORY_SEPARATOR . 'Anggota.php';
    $enumPath = 'Generated' . DIRECTORY_SEPARATOR . 'Perpustakaan' . DIRECTORY_SEPARATOR . 'StatusBuku.php';
    $ternaryPath = 'Generated' . DIRECTORY_SEPARATOR . 'Perpustakaan' . DIRECTORY_SEPARATOR . 'PeminjamanBukuCabangAssociation.php';
    $stateMachinePath = 'Generated' . DIRECTORY_SEPARATOR . 'Perpustakaan' . DIRECTORY_SEPARATOR . 'SiklusPeminjaman.php';
    $visualizationPath = 'Generated' . DIRECTORY_SEPARATOR . 'Perpustakaan' . DIRECTORY_SEPARATOR . 'ModelVisualization.php';

    $assert(count($files) === 15, 'Expected two enums, seven classes, four relationship classes, one state machine, and visualization data.');
    $assert(str_contains($files[$personPath], 'public int $id;'), 'Integer property is missing.');
    $assert(str_contains($files[$personPath], 'public function namaLengkap(?string $sapaan): string'), 'Operation signature is missing.');
    $assert(str_contains($files[$personPath], 'LogicException'), 'Signature-only operation must have an explicit stub.');
    $assert(str_contains($files[$personPath], 'public bool $aktif;'), 'Boolean property is missing.');
    $assert(str_contains($files[$memberPath], 'class Anggota extends Orang'), 'Generalization was not generated.');
    $assert(str_contains($files[$enumPath], "case Tersedia = 'tersedia';"), 'Enum case is missing.');
    $assert(str_contains($files[$ternaryPath], 'public Buku $buku;'), 'Ternary relationship participant is missing.');
    $assert(str_contains($files[$ternaryPath], "'cabang' => '0..1'"), 'Participant multiplicity metadata is missing.');
    $assert(str_contains($files[$stateMachinePath], 'public function transition(string $event): string'), 'Executable state transition method is missing.');
    $assert(str_contains($files[$visualizationPath], "'useCaseDiagrams' =>"), 'Use case visualization data is missing.');
    $assert(str_contains($files[$visualizationPath], "'communicationDiagrams' =>"), 'Communication visualization data is missing.');
});

$test('generates nullable properties with null defaults', static function () use ($loader, $validator, $generator, $assert): void {
    $temporaryFile = tempnam(sys_get_temp_dir(), 'xtuml-nullable-');
    if ($temporaryFile === false) {
        throw new RuntimeException('Could not create temporary test input.');
    }

    try {
        file_put_contents($temporaryFile, json_encode([
            'namespace' => 'Generated\\Nullable',
            'classes' => [[
                'name' => 'Record',
                'attributes' => [
                    ['name' => 'comment', 'type' => 'string', 'nullable' => true],
                    ['name' => 'metadata', 'type' => 'mixed', 'nullable' => true],
                ],
            ]],
        ], JSON_THROW_ON_ERROR));

        $model = $loader->load($temporaryFile);
        $validator->validate($model);
        $files = $generator->generate($model);
        $source = reset($files);

        $assert(is_string($source), 'Generator did not return PHP source.');
        $assert(str_contains($source, 'public ?string $comment = null;'), 'Nullable string property is invalid.');
        $assert(str_contains($source, 'public mixed $metadata = null;'), 'Nullable mixed property is invalid.');
    } finally {
        unlink($temporaryFile);
    }
});

$test('compiles files and prevents accidental overwrite', static function () use ($compiler, $expectCompilerException, $assert, $removeDirectory, $examplePath): void {
    $outputDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xtuml-compiler-' . bin2hex(random_bytes(6));
    try {
        $files = $compiler->compile($examplePath, $outputDirectory);
        $assert(count($files) === 15, 'Expected fifteen generated PHP files including state machine and visualization data.');
        foreach ($files as $file) {
            $assert(is_file($file), sprintf('Generated PHP file does not exist: %s.', $file));
            require_once $file;
        }

        $member = new Generated\Perpustakaan\Anggota();
        $member->id = 42;
        $member->nama = 'Ayu';
        $assert($member->id === 42 && $member->nama === 'Ayu', 'Generated member class did not behave as expected.');
        $loan = new Generated\Perpustakaan\Peminjaman();
        $loan->status = Generated\Perpustakaan\StatusPeminjaman::Aktif;
        $assert($loan->status === Generated\Perpustakaan\StatusPeminjaman::Aktif, 'Generated loan status enum is not usable.');
        $multiplicity = Generated\Perpustakaan\PeminjamanBukuCabangAssociation::PARTICIPANT_MULTIPLICITY;
        $assert(count($multiplicity) === 3, 'Ternary association metadata is incomplete.');
        $diagramData = Generated\Perpustakaan\ModelVisualization::toArray();
        $assert(count($diagramData) === 7, 'Expected class, state machine, and five additional diagram data sets.');
        $assert(count($diagramData['classDiagram']['classes']) === 7, 'Generated class diagram data is incomplete.');
        $assert(count($diagramData['classDiagram']['associations']) === 4, 'Generated class diagram relationships are missing.');
        $assert(count($diagramData['useCaseDiagrams']) === 4, 'Generated use case diagram data is missing.');
        $assert(count($diagramData['activityDiagrams']) === 1, 'Generated activity diagram data is missing.');
        $assert($diagramData['sequenceDiagrams'][0]['messages'][0]['message'] === 'cariBuku()', 'Generated sequence messages are incorrect.');
        $assert($diagramData['communicationDiagrams'][0]['messages'][0]['message'] === 'cariBuku()', 'Generated communication messages are incorrect.');
        $assert($diagramData['stateMachineDiagrams'][0]['initialState'] === 'Aktif', 'Generated state machine data is incorrect.');
        $assert(count($diagramData['interactionOverviewDiagrams']) === 1, 'Generated interaction overview data is missing.');

        $classDiagramSvg = Generated\Perpustakaan\ModelVisualization::renderClassDiagramSvg();
        $stateDiagramSvg = Generated\Perpustakaan\ModelVisualization::renderStateDiagramSvg();
        $assert(str_contains($classDiagramSvg, '<svg'), 'Class diagram SVG was not rendered.');
        $assert(str_contains($classDiagramSvg, 'PeminjamanBukuCabang'), 'Class diagram relationship is missing.');
        $assert(str_contains($stateDiagramSvg, 'SiklusPeminjaman'), 'State diagram is missing its machine name.');
        $assert(str_contains($stateDiagramSvg, 'tandaiTerlambat'), 'State diagram transition event is missing.');

        $loanLifecycle = new Generated\Perpustakaan\SiklusPeminjaman();
        $assert($loanLifecycle->currentState() === 'Aktif', 'State machine did not start in its initial state.');
        $assert($loanLifecycle->canTransition('tandaiTerlambat'), 'A valid state transition was not available.');
        $assert($loanLifecycle->transition('tandaiTerlambat') === 'Terlambat', 'State machine did not apply a valid transition.');
        $assert($loanLifecycle->transition('kembalikanBuku') === 'Dikembalikan', 'State machine did not apply the next valid transition.');
        $loanLifecycle->reset();
        $assert($loanLifecycle->currentState() === 'Aktif', 'State machine did not reset to its initial state.');
        $assert(!$loanLifecycle->canTransition('unknownEvent'), 'An invalid transition was reported as available.');
        try {
            $loanLifecycle->transition('unknownEvent');
            throw new RuntimeException('An invalid state transition should not succeed.');
        } catch (DomainException) {
        }

        try {
            (new Generated\Perpustakaan\Orang())->namaLengkap(null);
            throw new RuntimeException('An operation without a body should not return successfully.');
        } catch (LogicException) {
        }

        $expectCompilerException(
            static fn() => $compiler->compile($examplePath, $outputDirectory),
            'already exists'
        );

        $compiler->compile($examplePath, $outputDirectory, true);

        $visualization = $outputDirectory . DIRECTORY_SEPARATOR . 'Generated' . DIRECTORY_SEPARATOR
            . 'Perpustakaan' . DIRECTORY_SEPARATOR . 'ModelVisualization.php';
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($visualization);
        exec($command, $commandOutput, $exitCode);
        $assert($exitCode === 0, 'Running downloaded visualization PHP did not succeed.');
        $classDiagramPath = dirname($visualization) . DIRECTORY_SEPARATOR . 'class-diagram.svg';
        $stateDiagramPath = dirname($visualization) . DIRECTORY_SEPARATOR . 'state-diagram.svg';
        $assert(is_file($classDiagramPath), 'Running visualization PHP did not write the class diagram.');
        $assert(is_file($stateDiagramPath), 'Running visualization PHP did not write the state diagram.');
        $classDiagram = file_get_contents($classDiagramPath);
        $stateDiagram = file_get_contents($stateDiagramPath);
        $assert(
            is_string($classDiagram) && str_contains($classDiagram, 'Anggota'),
            'Generated class diagram does not contain model classes.'
        );
        $assert(
            is_string($stateDiagram) && str_contains($stateDiagram, 'tandaiTerlambat'),
            'Generated state diagram does not contain state transitions.'
        );
    } finally {
        $removeDirectory($outputDirectory);
    }
});

$test('rejects unsupported JSON fields and types', static function () use ($loader, $validator, $expectCompilerException): void {
    $temporaryFile = tempnam(sys_get_temp_dir(), 'xtuml-invalid-');
    if ($temporaryFile === false) {
        throw new RuntimeException('Could not create temporary test input.');
    }

    try {
        file_put_contents($temporaryFile, json_encode([
            'domain' => 'Invalid',
            'namespace' => 'Generated\\Invalid',
            'classes' => [[
                'name' => 'Thing',
                'attributes' => [['name' => 'value', 'type' => 'unsupported']],
            ]],
        ], JSON_THROW_ON_ERROR));

        $model = $loader->load($temporaryFile);
        $expectCompilerException(
            static fn() => $validator->validate($model),
            'Unsupported type'
        );

        file_put_contents($temporaryFile, '{"domain":"Generated","namespace":"Generated","classes":[],"extra":true}');
        $expectCompilerException(
            static fn() => $loader->load($temporaryFile),
            'unsupported field'
        );
    } finally {
        unlink($temporaryFile);
    }
});

$test('reports malformed JSON', static function () use ($loader, $expectCompilerException): void {
    $temporaryFile = tempnam(sys_get_temp_dir(), 'xtuml-invalid-json-');
    if ($temporaryFile === false) {
        throw new RuntimeException('Could not create temporary test input.');
    }

    try {
        file_put_contents($temporaryFile, '{"namespace":');
        $expectCompilerException(
            static fn() => $loader->load($temporaryFile),
            'Invalid JSON'
        );
    } finally {
        unlink($temporaryFile);
    }
});

$test('rejects a null nullable flag instead of silently defaulting it', static function () use ($loader, $expectCompilerException): void {
    $temporaryFile = tempnam(sys_get_temp_dir(), 'xtuml-null-flag-');
    if ($temporaryFile === false) {
        throw new RuntimeException('Could not create temporary test input.');
    }

    try {
        file_put_contents(
            $temporaryFile,
            '{"namespace":"Generated","classes":[{"name":"Thing","attributes":[{"name":"value","type":"string","nullable":null}]}]}'
        );
        $expectCompilerException(
            static fn() => $loader->load($temporaryFile),
            'nullable must be a boolean'
        );
    } finally {
        unlink($temporaryFile);
    }
});

$test('rejects inheritance cycles and associations with missing participants', static function () use ($loader, $validator, $expectCompilerException): void {
    $cycleJson = json_encode([
        'domain' => 'Cycle',
        'namespace' => 'Generated\\Cycle',
        'classes' => [
            ['name' => 'First', 'superclass' => 'Second'],
            ['name' => 'Second', 'superclass' => 'First'],
        ],
    ], JSON_THROW_ON_ERROR);
    $cycle = $loader->loadFromJson($cycleJson);
    $expectCompilerException(
        static fn() => $validator->validate($cycle),
        'Inheritance cycle'
    );

    $associationJson = json_encode([
        'domain' => 'Broken',
        'namespace' => 'Generated\\Broken',
        'classes' => [['name' => 'Known']],
        'associations' => [[
            'name' => 'UnknownPartner',
            'relationshipId' => 'R1',
            'participants' => [
                ['class' => 'Known', 'role' => 'known', 'multiplicity' => '1'],
                ['class' => 'Missing', 'role' => 'missing', 'multiplicity' => '0..*'],
            ],
        ]],
    ], JSON_THROW_ON_ERROR);
    $association = $loader->loadFromJson($associationJson);
    $expectCompilerException(
        static fn() => $validator->validate($association),
        'does not exist'
    );

    $stateMachineJson = json_encode([
        'domain' => 'Broken',
        'namespace' => 'Generated\\Broken',
        'classes' => [['name' => 'Order']],
        'stateMachines' => [[
            'name' => 'OrderLifecycle',
            'class' => 'Order',
            'initialState' => 'Pending',
            'states' => ['Pending', 'Paid'],
            'transitions' => [['from' => 'Pending', 'to' => 'Missing', 'event' => 'pay']],
        ]],
    ], JSON_THROW_ON_ERROR);
    $stateMachine = $loader->loadFromJson($stateMachineJson);
    $expectCompilerException(
        static fn() => $validator->validate($stateMachine),
        'undefined state'
    );

    $ambiguousMachineJson = json_encode([
        'domain' => 'Broken',
        'namespace' => 'Generated\\Broken',
        'classes' => [['name' => 'Loan']],
        'stateMachines' => [[
            'name' => 'LoanLifecycle',
            'class' => 'Loan',
            'initialState' => 'Active',
            'states' => ['Active', 'Returned', 'Cancelled'],
            'transitions' => [
                ['from' => 'Active', 'to' => 'Returned', 'event' => 'finish'],
                ['from' => 'Active', 'to' => 'Cancelled', 'event' => 'finish'],
            ],
        ]],
    ], JSON_THROW_ON_ERROR);
    $ambiguousMachine = $loader->loadFromJson($ambiguousMachineJson);
    $expectCompilerException(
        static fn() => $validator->validate($ambiguousMachine),
        'Ambiguous event'
    );

    $collidingMachineJson = json_encode([
        'domain' => 'Broken',
        'namespace' => 'Generated\\Broken',
        'classes' => [['name' => 'LoanLifecycle']],
        'stateMachines' => [[
            'name' => 'LoanLifecycle',
            'class' => 'LoanLifecycle',
            'initialState' => 'Active',
            'states' => ['Active'],
            'transitions' => [],
        ]],
    ], JSON_THROW_ON_ERROR);
    $collidingMachine = $loader->loadFromJson($collidingMachineJson);
    $expectCompilerException(
        static fn() => $validator->validate($collidingMachine),
        'conflicts'
    );
});

$test('rejects diagram flows that reference unknown nodes', static function () use ($loader, $validator, $expectCompilerException): void {
    $diagramJson = json_encode([
        'domain' => 'Broken',
        'namespace' => 'Generated\\Broken',
        'classes' => [['name' => 'Order']],
        'diagrams' => [
            'activities' => [[
                'name' => 'Broken flow',
                'initial' => 'Start',
                'nodes' => [
                    ['name' => 'Start', 'type' => 'initial'],
                    ['name' => 'Finish', 'type' => 'final'],
                ],
                'transitions' => [['from' => 'Start', 'to' => 'Missing']],
            ]],
        ],
    ], JSON_THROW_ON_ERROR);
    $model = $loader->loadFromJson($diagramJson);
    $expectCompilerException(
        static fn() => $validator->validate($model),
        'undefined node'
    );
});

fwrite(STDOUT, sprintf('%d passed, %d failed.%s', $passed, $failed, PHP_EOL));
exit($failed === 0 ? 0 : 1);
