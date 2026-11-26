<?php

declare(strict_types=1);

namespace XtUmlCompiler;

use XtUmlCompiler\Diagnostic\CompilerException;
use XtUmlCompiler\Generation\PhpGenerator;
use XtUmlCompiler\Input\JsonModelLoader;
use XtUmlCompiler\Validation\ModelValidator;

final class Compiler
{
    public function __construct(
        private readonly JsonModelLoader $loader,
        private readonly ModelValidator $validator,
        private readonly PhpGenerator $generator
    ) {
    }

    /**
     * Compile a JSON model and return the paths of generated PHP files.
     *
     * @return list<string>
     */
    public function compile(string $inputPath, string $outputDirectory, bool $overwrite = false): array
    {
        $model = $this->loader->load($inputPath);
        $this->validator->validate($model);
        $files = $this->generator->generate($model);
        $outputDirectory = $this->normalizeDirectory($outputDirectory);

        if (file_exists($outputDirectory) && !is_dir($outputDirectory)) {
            throw new CompilerException(sprintf('Output path is not a directory: %s', $outputDirectory));
        }

        $targets = [];
        foreach ($files as $relativePath => $contents) {
            $target = $outputDirectory . DIRECTORY_SEPARATOR . $relativePath;
            if (file_exists($target) && !$overwrite) {
                throw new CompilerException(sprintf(
                    'Output file already exists: %s. Use --force to overwrite it.',
                    $target
                ));
            }
            $targets[$target] = $contents;
        }

        foreach ($targets as $target => $contents) {
            $directory = dirname($target);
            if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
                throw new CompilerException(sprintf('Could not create output directory: %s', $directory));
            }

            if ($overwrite) {
                $written = file_put_contents($target, $contents, LOCK_EX);
                if ($written !== strlen($contents)) {
                    throw new CompilerException(sprintf('Could not write output file: %s', $target));
                }
                continue;
            }

            $handle = fopen($target, 'x');
            if ($handle === false) {
                throw new CompilerException(sprintf(
                    'Could not create output file (it may already exist): %s',
                    $target
                ));
            }

            $written = fwrite($handle, $contents);
            $flushed = fflush($handle);
            fclose($handle);

            if ($written !== strlen($contents) || !$flushed) {
                unlink($target);
                throw new CompilerException(sprintf('Could not write output file: %s', $target));
            }
        }

        return array_keys($targets);
    }

    private function normalizeDirectory(string $directory): string
    {
        if ($directory === '') {
            throw new CompilerException('Output directory must not be empty.');
        }

        $normalized = rtrim($directory, "/\\");
        if ($normalized === '' || preg_match('/^[A-Za-z]:$/', $normalized) === 1) {
            return $normalized . DIRECTORY_SEPARATOR;
        }

        return $normalized;
    }
}
