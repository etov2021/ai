<?php

declare(strict_types=1);

namespace Ai\Skill;

use Ai\Contract\ToolInterface;
use Ai\Exception\ToolException;
use Ai\Message\ToolDefinition;

/** Вграден инструмент load_skill: връща пълните инструкции на умение, назначено на агента. */
final class LoadSkillTool implements ToolInterface
{
    public const NAME = 'load_skill';

    /** @var array<string, SkillRecord> */
    private array $skills = [];

    /** @param list<SkillRecord> $skills */
    public function __construct(array $skills)
    {
        foreach ($skills as $skill) {
            $this->skills[$skill->code] = $skill;
        }
    }

    public function definition(): ToolDefinition
    {
        return new ToolDefinition(self::NAME, 'Зарежда подробните инструкции на умение по неговия код. Викай го, когато задачата съвпада с описанието на умение.', [
            'type' => 'object',
            // enum: моделът може да поиска само назначените умения; всичко друго се отхвърля от валидатора.
            'properties' => ['code' => ['type' => 'string', 'enum' => array_keys($this->skills)]],
            'required' => ['code'],
        ]);
    }

    public function execute(array $arguments): string
    {
        $skill = $this->skills[(string) ($arguments['code'] ?? '')] ?? throw new ToolException('Непознато умение.');

        return sprintf("Умение \"%s\". Следвай тези инструкции за текущата задача:\n\n%s", $skill->name, $skill->instructions);
    }

    /**
     * Каталогът, който се добавя към инструкциите на агента: само код и описание, без пълния текст.
     *
     * @param list<SkillRecord> $skills
     */
    public static function catalog(array $skills): string
    {
        $lines = array_map(static fn (SkillRecord $s): string => sprintf('- %s: %s', $s->code, $s->description), $skills);

        return "\n\nУМЕНИЯ: имаш следните умения. Когато задачата съвпада с описание, първо извикай " . self::NAME
            . " с кода му и следвай върнатите инструкции.\n" . implode("\n", $lines);
    }
}
