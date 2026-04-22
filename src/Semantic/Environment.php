<?php

declare(strict_types=1);

namespace App\Semantic;

final class Environment
{
    /** @var array<string, Symbol> */
    private array $symbols = [];

    public function __construct(
        public readonly string $name,
        public readonly ?Environment $previous = null,
    ) {}

    public function declare(string $name, Symbol $symbol): bool
    {
        if (array_key_exists($name, $this->symbols)) {
            return false;
        }

        $this->symbols[$name] = $symbol;

        return true;
    }

    public function lookup(string $name): ?Symbol
    {
        if (array_key_exists($name, $this->symbols)) {
            return $this->symbols[$name];
        }

        return $this->previous?->lookup($name);
    }

    public function getGlobal(): Environment
    {
        $current = $this;

        while ($current->previous !== null) {
            $current = $current->previous;
        }

        return $current;
    }

    /** @return array<string, Symbol> */
    public function getAllSymbols(): array
    {
        return $this->symbols;
    }
}
