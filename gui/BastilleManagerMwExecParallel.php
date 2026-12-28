<?php
declare(strict_types=1);

/**
 * Parallel Command Execution Handler for Bastille Manager
 */
class BastilleManagerMwExecParallel
{
    private array $commands = [];
    private array $results = [];
    private float $executionTime = 0.0;

    /**
     * @param string[] $commands Array of shell commands to execute
     */
    public function __construct(array $commands = [])
    {
        $this->commands = $commands;
    }

    /**
     * Executes commands in parallel using proc_open (Sequential read)
     * @return array<mixed>
     */
    public function executeOriginal(): array
    {
        $this->results = [];
        $processes = [];
        $startTime = microtime(true);

        foreach ($this->commands as $key => $command) {
            $process = proc_open($command, [
                1 => ['pipe', 'w'], // stdout
                2 => ['pipe', 'w']  // stderr
            ], $pipes);

            if (is_resource($process)) {
                $processes[$key] = ['proc' => $process, 'pipes' => $pipes];
            }
        }

        foreach ($processes as $key => $item) {
            $stdout = stream_get_contents($item['pipes'][1]);
            $stderr = stream_get_contents($item['pipes'][2]);

            fclose($item['pipes'][1]);
            fclose($item['pipes'][2]);

            $returnCode = proc_close($item['proc']);

            $this->results[$key] = [
                'stdout'      => $stdout ?: '',
                'stderr'      => $stderr ?: '',
                'return_code' => $returnCode
            ];
        }

        $this->executionTime = round((microtime(true) - $startTime) * 1000, 2);
        return $this->results;
    }

    /**
     * Executes commands in parallel using stream_select for non-blocking I/O.
     * It waits until every command has ended, however long it stays silent.
     * A command is done when its process ends: a daemon it leaves behind keeps the pipes open.
     * @param int $timeout Seconds before the commands still running are killed, 0 for no limit
     * @return array<mixed>
     */
    public function executeWithSelect(int $timeout = 0): array
    {
        $this->results = [];
        $running = [];
        $startTime = microtime(true);

        foreach ($this->commands as $key => $command) {
            $process = proc_open($command, [
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w']
            ], $pipes);

            $this->results[$key] = [
                'stdout'      => '',
                'stderr'      => '',
                'return_code' => -1
            ];
            if (is_resource($process)) {
                stream_set_blocking($pipes[1], false);
                stream_set_blocking($pipes[2], false);
                $running[$key] = ['proc' => $process, 'open' => [1 => $pipes[1], 2 => $pipes[2]]];
            }
        }

        $names = [1 => 'stdout', 2 => 'stderr'];
        while (!empty($running)) {
            $read = [];
            foreach ($running as $item) {
                foreach ($item['open'] as $pipe) {
                    $read[] = $pipe;
                }
            }
            if (empty($read)) {
                usleep(10000);
            } else {
                $write = $except = null;
                stream_select($read, $write, $except, 0, 100000);
            }

            foreach (array_keys($running) as $key) {
                // the state is read before the pipes, so nothing written before the exit is lost
                $status = proc_get_status($running[$key]['proc']);
                foreach ($running[$key]['open'] as $fd => $pipe) {
                    $this->results[$key][$names[$fd]] .= (string)stream_get_contents($pipe);
                    if (feof($pipe)) {
                        fclose($pipe);
                        unset($running[$key]['open'][$fd]);
                    }
                }
                $expired = $timeout > 0 && microtime(true) - $startTime > $timeout;
                if ($status['running'] && !$expired) {
                    continue;
                }
                if ($status['running']) {
                    proc_terminate($running[$key]['proc'], 9);
                } else {
                    $this->results[$key]['return_code'] = $status['exitcode'];
                }
                foreach ($running[$key]['open'] as $pipe) {
                    fclose($pipe);
                }
                proc_close($running[$key]['proc']);
                unset($running[$key]);
            }
        }

        $this->executionTime = round((microtime(true) - $startTime) * 1000, 2);
        return $this->results;
    }


    public function executeDetached(): void
    {
        $command = $this->commands[0] ?? '';
        if (empty($command)) return;

        // nohup: the command survives a hangup sent by the web server. It runs inside sh -c so a
        // chain such as "a && b" is protected as a whole. The trailing "&" makes the intermediate
        // shell exit at once: the command is adopted by init instead of staying a child of this
        // PHP process that nobody waits for (a zombie, which posix_kill($pid, 0) reports alive).
        $command = '/usr/bin/nohup /bin/sh -c ' . escapeshellarg($command) . ' &';

        $process = proc_open($command, [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', '/dev/null', 'w'],
        ], $pipes);

        if (is_resource($process)) {
            //Do not call proc_close — leave the process orphaned. PHP's garbage collector will close the resource without waiting
            unset($process);
        }
    }

    /**
     * Gets total execution time in ms
     * @return string
     */
    public function getMs(): string
    {
        return "{$this->executionTime}ms";
    }
}