<?php

namespace App\Services;

use App\Exceptions\ProtectedEngineException;
use JsonException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class ProtectedEngineService
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function run(string $action, array $payload): array
    {
        $binaryPath = $this->resolveBinaryPath();

        if ($this->shouldUseInlineRunner($binaryPath)) {
            return app(DevEngineService::class)->run($action, $payload);
        }

        if ($binaryPath === '') {
            throw new RuntimeException('Protected engine binary is not configured.');
        }

        try {
            $input = json_encode([
                'action' => $action,
                'payload' => $payload,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new RuntimeException('Failed to encode protected engine payload.', 0, $exception);
        }

        $process = new Process($this->commandFor($binaryPath));
        $process->setInput($input);
        $process->setTimeout((float) config('protected_engine.timeout', 10));

        try {
            $process->mustRun();
        } catch (ProcessTimedOutException $exception) {
            throw new RuntimeException('Protected engine request timed out.', 0, $exception);
        } catch (ProcessFailedException $exception) {
            $stderr = trim($process->getErrorOutput());
            $message = $stderr !== ''
                ? 'Protected engine process failed: '.$stderr
                : 'Protected engine process failed.';

            throw new RuntimeException($message, 0, $exception);
        }

        $stdout = trim($process->getOutput());
        if ($stdout === '') {
            throw new RuntimeException('Protected engine returned an empty response.');
        }

        try {
            $decoded = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Protected engine returned invalid JSON.', 0, $exception);
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('Protected engine returned an invalid response.');
        }

        if (($decoded['success'] ?? false) !== true) {
            $message = is_string($decoded['error'] ?? null) && $decoded['error'] !== ''
                ? $decoded['error']
                : 'Protected engine request failed.';

            throw new ProtectedEngineException($message, $decoded);
        }

        return $decoded;
    }

    /**
     * @return array<int, string>
     */
    private function commandFor(string $binaryPath): array
    {
        if (strtolower(pathinfo($binaryPath, PATHINFO_EXTENSION)) === 'php') {
            return [PHP_BINARY, $binaryPath];
        }

        return [$binaryPath];
    }

    private function shouldUseInlineRunner(string $binaryPath): bool
    {
        if (! function_exists('proc_open')) {
            return true;
        }

        if (strtolower(pathinfo($binaryPath, PATHINFO_EXTENSION)) === 'php') {
            return true;
        }

        return $binaryPath === '' || ! is_file($binaryPath);
    }

    private function resolveBinaryPath(): string
    {
        $binaryPath = (string) config('protected_engine.binary_path');
        if ($binaryPath !== '' && is_file($binaryPath)) {
            return $binaryPath;
        }

        if (app()->environment(['local', 'testing'])) {
            $fallbackPath = (string) config('protected_engine.local_fallback_path');
            if ($fallbackPath !== '' && is_file($fallbackPath)) {
                return $fallbackPath;
            }
        }

        return $binaryPath;
    }
}
