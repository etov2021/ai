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
            foreach (explode("\n", $m[1]) as $line) {
                // Само прости редове "ключ: стойност"; вложени структури не се поддържат.
                if (preg_match('/^([A-Za-z_-]+):\s*(.*)$/', $line, $kv) === 1) {
                    $meta[strtolower($kv[1])] = trim($kv[2], " \t\"'");
                }
            }
            $body = trim($m[2]);
        }

        $name = $meta['name'] ?? '';
        $code = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));

        return [
            'code' => preg_match('/^[a-z][a-z0-9_-]{1,39}$/', $code) === 1 ? $code : '',
            'name' => $name,
            'description' => $meta['description'] ?? '',
            'instructions' => $body,
        ];
    }
}
