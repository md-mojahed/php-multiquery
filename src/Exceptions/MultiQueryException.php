<?php

namespace Mojahed\Raw\Exceptions;

use Exception;

class MultiQueryException extends Exception
{
    /** @var int */
    private $failedIndex = -1;

    /** @var string */
    private $queryError = '';

    /** @var array */
    private $results = [];

    public static function fromFailedQuery(int $index, string $error, array $results = []): self
    {
        $e              = new self("MultiQuery failed on index [{$index}]: {$error}");
        $e->failedIndex = $index;
        $e->queryError  = $error;
        $e->results     = $results;
        return $e;
    }

    public static function binaryNotFound(string $path): self
    {
        return new self("msquery binary not found at [{$path}].");
    }

    public static function executionFailed(string $error): self
    {
        return new self("msquery execution failed: {$error}");
    }

    public function getFailedIndex(): int  { return $this->failedIndex; }
    public function getErrorString(): string { return $this->queryError; }
    public function getResults(): array    { return $this->results; }
}
