<?php

declare(strict_types=1);

namespace Ai\Evaluation;

final readonly class EvalCase
{
    /** @param array<string, mixed> $checks */
    public function __construct(
        public int $id,
        public int $setId,
        public string $name,
        public string $input,
        public array $checks,
    ) {
    }
}
