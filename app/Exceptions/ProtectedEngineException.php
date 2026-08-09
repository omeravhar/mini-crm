<?php

namespace App\Exceptions;

use RuntimeException;

class ProtectedEngineException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $engineResponse
     */
    public function __construct(
        string $message,
        private readonly array $engineResponse = [],
    ) {
        parent::__construct($message);
    }

    /**
     * @return array<string, mixed>
     */
    public function engineResponse(): array
    {
        return $this->engineResponse;
    }

    public function engineCode(): ?string
    {
        $code = $this->engineResponse['code'] ?? null;

        return is_string($code) && $code !== '' ? $code : null;
    }
}
