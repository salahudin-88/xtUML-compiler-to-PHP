<?php

declare(strict_types=1);

namespace XtUmlCompiler\Cli;

use XtUmlCompiler\Compiler;
use XtUmlCompiler\Diagnostic\CompilerException;

final class CompileCommand
{
    public function __construct(private readonly Compiler $compiler)
    {
    }

    /**
     * @param list<string> $arguments
     */
    public function run(array $arguments): int
    {
        try {
            $options = $this->parseArguments(array_slice($arguments, 1));
            if ($options['help']) {
                fwrite(STDOUT, $this->usage());
                return 0;
            }
            if ($options['input'] === null) {
                throw new CompilerException('Missing required --input option.');
            }

            $files = $this->compiler->compile(
                $options['input'],
                $options['output'],
                $options['force']
            );
            fwrite(STDOUT, sprintf(
                "Generated %d PHP file(s) in %s.%s",
                count($files),
                $options['output'],
                PHP_EOL
            ));

            return 0;
        } catch (CompilerException $exception) {
            fwrite(STDERR, 'Error: ' . $exception->getMessage() . PHP_EOL);
            return 1;
        }
    }

    /**
     * @param list<string> $arguments
     * @return array{input: ?string, output: string, force: bool, help: bool}
     */
    private function parseArguments(array $arguments): array
    {
        $options = [
            'input' => null,
            'output' => 'output',
            'force' => false,
            'help' => false,
        ];

        for ($index = 0; $index < count($arguments); $index++) {
            $argument = $arguments[$index];
            if ($argument === '--help' || $argument === '-h') {
                $options['help'] = true;
                continue;
            }
            if ($argument === '--force') {
                $options['force'] = true;
                continue;
            }

            $option = null;
            $value = null;
            if (str_starts_with($argument, '--input=')) {
                $option = 'input';
                $value = substr($argument, strlen('--input='));
            } elseif (str_starts_with($argument, '--output=')) {
                $option = 'output';
                $value = substr($argument, strlen('--output='));
            } elseif ($argument === '--input' || $argument === '-i') {
                $option = 'input';
            } elseif ($argument === '--output' || $argument === '-o') {
                $option = 'output';
            } else {
                throw new CompilerException(sprintf('Unknown option "%s".', $argument));
            }

            if ($value === null) {
                $index++;
                $value = $arguments[$index] ?? null;
            }
            if (!is_string($value) || $value === '' || str_starts_with($value, '-')) {
                throw new CompilerException(sprintf('Option --%s requires a value.', $option));
            }

            if ($options[$option] !== null && $option === 'input') {
                throw new CompilerException('Option --input can only be provided once.');
            }
            $options[$option] = $value;
        }

        return $options;
    }

    private function usage(): string
    {
        return <<<USAGE
Usage: php bin/xtuml-php.php --input <model.json> [--output <directory>] [--force]

Options:
  -i, --input    JSON model file to compile (required)
  -o, --output   Output directory (default: output)
      --force    Overwrite generated files that already exist
  -h, --help     Show this help

USAGE;
    }
}
