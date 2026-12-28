<?php

declare(strict_types=1);

namespace App;

/**
 * Reads settings from environment variables, with an optional .env file
 * for local development. No secrets are kept in the code.
 */
final class Config
{
    /** @param array<string, string> $values */
    private function __construct(private readonly array $values)
    {
    }

    public static function load(?string $envFile = null): self
    {
        $values = [];
        if ($envFile !== null && is_readable($envFile)) {
            foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$key, $value] = array_map('trim', explode('=', $line, 2));
                $values[$key] = trim($value, "\"'");
            }
        }

        // Real environment variables win over the .env file.
        foreach (['DB_DSN', 'DB_USER', 'DB_PASSWORD', 'DAILY_CAPACITY_HOURS', 'WEBHOOK_SECRET'] as $key) {
            $env = getenv($key);
            if ($env !== false) {
                $values[$key] = $env;
            }
        }

        return new self($values);
    }

    public function get(string $key, ?string $default = null): string
    {
        $value = $this->values[$key] ?? $default;
        if ($value === null) {
            throw new \RuntimeException("Missing setting: {$key}");
        }

        return $value;
    }
}
