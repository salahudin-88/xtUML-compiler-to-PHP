#!/usr/bin/env php
<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

$compiler = new XtUmlCompiler\Compiler(
    new XtUmlCompiler\Input\JsonModelLoader(),
    new XtUmlCompiler\Validation\ModelValidator(),
    new XtUmlCompiler\Generation\PhpGenerator()
);

exit((new XtUmlCompiler\Cli\CompileCommand($compiler))->run($argv));
