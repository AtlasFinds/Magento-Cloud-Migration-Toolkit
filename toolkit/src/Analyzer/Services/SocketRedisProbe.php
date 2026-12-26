<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Analyzer\Services;

/**
 * Lightweight RESP-protocol Redis probe requiring no external C extension.
 */
final readonly class SocketRedisProbe implements RedisProbeInterface
{
    public function __construct(
        private string $host,
        private int $port = 6379,
        private float $timeoutSeconds = 3.0,
    ) {
    }

    public function ping(): bool
    {
        $response = $this->sendCommand("PING\r\n");

        return $response !== null && str_contains($response, 'PONG');
    }

    /**
     * @return array<string, string>
     */
    public function info(): array
    {
        $raw = $this->sendCommand("INFO\r\n");
        if ($raw === null) {
            return [];
        }

        $parsed = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '$')) {
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $key = substr($line, 0, $pos);
                $val = substr($line, $pos + 1);
                $parsed[$key] = $val;
            }
        }

        return $parsed;
    }

    private function sendCommand(string $command): ?string
    {
        $socket = @fsockopen($this->host, $this->port, $errno, $errstr, $this->timeoutSeconds);
        if ($socket === false) {
            return null;
        }

        stream_set_timeout($socket, (int) ceil($this->timeoutSeconds));
        fwrite($socket, $command);

        $firstLine = fgets($socket);
        if ($firstLine === false) {
            fclose($socket);
            return null;
        }

        if (str_starts_with($firstLine, '+') || str_starts_with($firstLine, '-')) {
            fclose($socket);
            return $firstLine;
        }

        if (str_starts_with($firstLine, '$')) {
            $length = (int) substr(trim($firstLine), 1);
            if ($length <= 0) {
                fclose($socket);
                return '';
            }

            $buffer = '';
            while (strlen($buffer) < $length && !feof($socket)) {
                $remaining = $length - strlen($buffer);
                if ($remaining <= 0) {
                    break;
                }
                $chunk = fread($socket, $remaining);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $buffer .= $chunk;
            }
            fclose($socket);

            return $buffer;
        }

        fclose($socket);

        return $firstLine;
    }
}
