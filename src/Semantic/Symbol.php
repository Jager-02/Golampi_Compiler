<?php

declare(strict_types=1);

namespace App\Semantic;

final class Symbol
{
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $scopeName,
        public readonly string $category,
        public mixed $value,
        public readonly int $line,
        public readonly int $column,
        /** @var array<int, string> Tipos de parámetros (solo para funciones de usuario) */
        public readonly array $params = [],
        public readonly bool  $isUserDefined = false,
        public readonly bool  $isConstant = false,
    ) {}
}
