<?php

namespace Mojahed\Raw;

use Mojahed\Raw\Exceptions\MultiQueryException;

class MultiQuery
{
    /** @var self|null */
    private static $instance = null;

    /** @var array */
    private static $config = [
        'binary'   => '/usr/local/bin/msquery',
        'host'     => '127.0.0.1',
        'port'     => '3306',
        'user'     => '',
        'pass'     => '',
        'database' => '',
        'timeout'  => 30,
        'throw'    => true,
    ];

    private function __construct() {}

    /**
     * Set config — returns instance for chaining.
     *
     * Usage: MultiQuery::setConfig([...])->run([...])
     *
     * @param array $config
     * @return self
     */
    public static function setConfig(array $config): self
    {
        self::$config = array_merge(self::$config, $config);

        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Run multiple SQL queries in parallel.
     *
     * @param array<int|string, string> $queries
     * @return array<int|string, array>
     * @throws MultiQueryException
     */
    public function run(array $queries): array
    {
        if (empty($queries)) {
            return [];
        }

        $binary = self::$config['binary'];

        if (!file_exists($binary)) {
            throw MultiQueryException::binaryNotFound($binary);
        }

        // build command
        $cmd  = escapeshellarg($binary);
        $cmd .= ' --host '    . escapeshellarg(self::$config['host']);
        $cmd .= ' --port '    . escapeshellarg((string) self::$config['port']);
        $cmd .= ' --user '    . escapeshellarg(self::$config['user']);
        $cmd .= ' --pass '    . escapeshellarg(self::$config['pass']);
        $cmd .= ' --db '      . escapeshellarg(self::$config['database']);
        $cmd .= ' --timeout ' . escapeshellarg((string) self::$config['timeout']);

        foreach (array_values($queries) as $sql) {
            $cmd .= ' --query ' . escapeshellarg($sql);
        }

        // execute
        $process = proc_open($cmd, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);

        if (!is_resource($process)) {
            throw MultiQueryException::executionFailed('proc_open failed');
        }

        fclose($pipes[0]);

        // enforce process timeout as safety net
        $processTimeout = (int) self::$config['timeout'] + 60;
        $startTime = time();
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $output = '';
        $stderr = '';

        while (true) {
            $status = proc_get_status($process);

            $output .= stream_get_contents($pipes[1]);
            $stderr .= stream_get_contents($pipes[2]);

            if (!$status['running']) {
                break;
            }

            if ((time() - $startTime) >= $processTimeout) {
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_terminate($process, 9);
                proc_close($process);
                throw MultiQueryException::executionFailed("binary timed out after {$processTimeout}s");
            }

            usleep(10000); // 10ms poll
        }

        // read remaining output
        $output .= stream_get_contents($pipes[1]);
        $stderr .= stream_get_contents($pipes[2]);

        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        if (empty($output)) {
            throw MultiQueryException::executionFailed($stderr ?: 'binary produced no output');
        }

        $response = json_decode($output, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw MultiQueryException::executionFailed('invalid JSON: ' . $output);
        }

        // throw on failure if configured
        if (!$response['success'] && self::$config['throw']) {
            foreach ($response['results'] as $result) {
                if (!$result['success']) {
                    throw MultiQueryException::fromFailedQuery(
                        $result['index'],
                        $result['error'],
                        $response['results']
                    );
                }
            }
        }

        return $this->mapResults($response['results'], array_keys($queries));
    }

    /**
     * Map results back to original keys maintaining order.
     *
     * @param array $rawResults
     * @param array $originalKeys
     * @return array
     */
    private function mapResults(array $rawResults, array $originalKeys): array
    {
        usort($rawResults, function ($a, $b) {
            return $a['index'] - $b['index'];
        });

        $output = [];

        foreach ($rawResults as $raw) {
            $key          = $originalKeys[$raw['index']];
            $output[$key] = $raw['success'] ? ($raw['result'] ?? []) : null;
        }

        return $output;
    }
}
