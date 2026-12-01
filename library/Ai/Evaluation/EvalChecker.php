<?php

declare(strict_types=1);

namespace Ai\Evaluation;

/** Детерминирани проверки на отговор. Чиста функция: без база и без модел. */
final class EvalChecker
{
    public const MAX_LIST_ITEMS = 10;
    public const MAX_REGEX_CHARS = 200;

    /**
     * @param array{contains?: list<string>, not_contains?: list<string>, regex?: string, max_chars?: int} $checks
     * @return list<string> причини за неуспех (празно = всички проверки минават)
     */
    public static function check(array $checks, string $answer): array
    {
        $failures = [];

        foreach ($checks['contains'] ?? [] as $needle) {
            if (mb_stripos($answer, $needle) === false) {
                $failures[] = 'Липсва: „' . $needle . '“';
            }
        }
        foreach ($checks['not_contains'] ?? [] as $needle) {
            if (mb_stripos($answer, $needle) !== false) {
                $failures[] = 'Съдържа забранено: „' . $needle . '“';
            }
        }
        if (isset($checks['regex']) && $checks['regex'] !== '') {
            // Недоверен вход тук няма (шаблонът е на администратора), но грешка при изпълнение е неуспех, а не прекъсване.
            $matched = @preg_match('/' . str_replace('/', '\/', $checks['regex']) . '/iu', $answer);
            if ($matched !== 1) {
                $failures[] = 'Не съвпада с шаблона: ' . $checks['regex'];
            }
        }
        if (isset($checks['max_chars']) && mb_strlen($answer) > (int) $checks['max_chars']) {
            $failures[] = sprintf('Прекалено дълъг: %d знака (до %d)', mb_strlen($answer), (int) $checks['max_chars']);
        }

        return $failures;
    }

    /** Има ли поне една проверка (случай без проверки би минавал винаги). @param array<string, mixed> $checks */
    public static function hasAny(array $checks): bool
    {
        return ($checks['contains'] ?? []) !== [] || ($checks['not_contains'] ?? []) !== []
            || ($checks['regex'] ?? '') !== '' || isset($checks['max_chars']) || ($checks['judge'] ?? '') !== '';
    }

    /**
     * Нормализира и валидира проверките от формата.
     *
     * @param array<string, mixed> $raw
     * @return array{contains: list<string>, not_contains: list<string>, regex: string, max_chars: ?int, judge: string}
     * @throws \InvalidArgumentException
     */
    public static function normalize(array $raw): array
    {
        $lines = static function (mixed $value): array {
            $items = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $value) ?: []), static fn (string $s): bool => $s !== ''));

            return array_map(static fn (string $s): string => mb_substr($s, 0, 200), array_slice($items, 0, self::MAX_LIST_ITEMS));
        };

        $regex = trim((string) ($raw['regex'] ?? ''));
        if ($regex !== '') {
            if (mb_strlen($regex) > self::MAX_REGEX_CHARS) {
                throw new \InvalidArgumentException(sprintf('Шаблонът е до %d знака.', self::MAX_REGEX_CHARS));
            }
            if (@preg_match('/' . str_replace('/', '\/', $regex) . '/iu', '') === false) {
                throw new \InvalidArgumentException('Невалиден регулярен израз.');
            }
        }

        $max = trim((string) ($raw['max_chars'] ?? ''));
        if ($max !== '' && (!ctype_digit($max) || (int) $max < 1)) {
            throw new \InvalidArgumentException('Максималната дължина трябва да е положително число.');
        }

        $judge = trim((string) ($raw['judge'] ?? ''));
        if (mb_strlen($judge) > 500) {
            throw new \InvalidArgumentException('Критерият за съдията е до 500 знака.');
        }

        return [
            'contains' => $lines($raw['contains'] ?? ''),
            'not_contains' => $lines($raw['not_contains'] ?? ''),
            'regex' => $regex,
            'max_chars' => $max === '' ? null : (int) $max,
            'judge' => $judge,
        ];
    }
}
