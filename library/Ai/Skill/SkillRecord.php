<?php

declare(strict_types=1);

namespace Ai\Skill;

final readonly class SkillRecord
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public string $description,
        public string $instructions,
        public bool $active,
        public ?string $source = null,
    ) {
    }
}
