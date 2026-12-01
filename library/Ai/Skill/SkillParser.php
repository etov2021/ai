<?php

declare(strict_types=1);

namespace Ai\Skill;

use Ai\Exception\AiException;

/** Чете SKILL.md: по избор блок "---" с name и description, после инструкциите. */
final class SkillParser
{
    /** @return array{code: string, name: string, description: string, instructions: string} */
    public static function parse(string $markdown): array
    {
        $markdown = str_replace("\r\n", "\n", trim(preg_replace('/^\xEF\xBB\xBF/', '', $markdown) ?? ''));
        if ($markdown === '') {
            throw new AiException('Файлът е празен.');
        }

        $meta = [];
        $body = $markdown;
        if (preg_match('/\A---\n(.*?)\n---[ \t]*(?:\n|\z)(.*)\z/s', $markdown, $m) === 1) {
            $meta = self::frontmatter($m[1]);
            $body = trim($m[2]);
        }

        $name = $meta['name'] ?? '';

        return [
            'code' => self::slug($name),
            'name' => $name,
            'description' => $meta['description'] ?? '',
            'instructions' => $body,
        ];
    }

    /** Код от текст: малки латински букви, цифри и тирета (до 40 знака); празно, ако не става за код. */
    public static function slug(string $text): string
    {
        $code = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $text), '-'));
        $code = rtrim(substr($code, 0, 40), '-');

        return preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $code) === 1 ? $code : '';
    }

    /**
     * Малко подмножество на YAML: "ключ: стойност", стойност на няколко реда (с отстъп) и блокове > и |.
     * Вложени структури (напр. metadata) се прескачат: ползват се само name и description.
     *
     * @return array<string, string>
     */
    private static function frontmatter(string $block): array
    {
        $meta = [];
        $key = null;
        $style = '';
        $lines = [];

        $flush = static function () use (&$meta, &$key, &$style, &$lines): void {
            if ($key === null) {
                return;
            }
            $parts = array_values(array_filter(array_map('trim', $lines), static fn (string $l): bool => $l !== ''));
            $value = $style === '|' ? implode("\n", array_map('trim', $lines)) : implode(' ', $parts);
            $meta[$key] = trim($value, " \t\n\"'");
            $key = null;
        };

        foreach (explode("\n", $block) as $line) {
            if (preg_match('/^([A-Za-z_][A-Za-z0-9_-]*):[ \t]*(.*)$/', $line, $kv) === 1) {
                $flush();
                $key = strtolower($kv[1]);
                $inline = trim($kv[2]);
                $style = preg_match('/^([>|])[+-]?$/', $inline, $b) === 1 ? $b[1] : '';
                $lines = $style === '' && $inline !== '' ? [$inline] : [];
            } elseif ($key !== null && ($line === '' || $line[0] === ' ' || $line[0] === "\t")) {
                $lines[] = $line;
            }
        }
        $flush();

        return $meta;
    }
}
