<?php

namespace AiAdmin\Service;

/**
 * Икона (Boxicons) за елемент от страничното меню на админа.
 *
 * Редът е: изрично избрана Boxicons икона в самото меню; иначе по името на елемента; иначе по старото име от Font Awesome 4
 * (в менюто има такива, а в този пакет иконите са Boxicons и излизат празни); иначе обща икона.
 */
final class MenuIcons
{
    private const DEFAULT = 'bx-grid-alt';

    // Редът има значение: по-конкретното (напр. "библиотека") е преди по-общото ("документи").
    private const BY_LABEL = [
        'начало' => 'bx-home-alt',
        'страници' => 'bx-file',
        'потребители' => 'bx-group',
        'системни' => 'bx-slider-alt',
        'настройки' => 'bx-cog',
        'бюлетин' => 'bx-news',
        'оценка' => 'bx-badge-check',
        'хранилище' => 'bx-hdd',
        'доставчици' => 'bx-plug',
        'модели' => 'bx-chip',
        'агенти' => 'bx-bot',
        'инструменти' => 'bx-wrench',
        'тестов чат' => 'bx-chat',
        'работни потоци' => 'bx-git-branch',
        'gmail' => 'bx-envelope',
        'библиотека' => 'bx-book-content',
        'документи' => 'bx-file-blank',
        'логове' => 'bx-line-chart',
        'mcp' => 'bx-server',
        'дизайнер' => 'bx-palette',
        'автоматизации' => 'bx-time-five',
        'задачи' => 'bx-task',
        'умения' => 'bx-bulb',
        'домейни' => 'bx-world',
        'навигация' => 'bx-menu',
        'преводи' => 'bx-globe',
        'езици' => 'bx-globe',
        'имейл' => 'bx-mail-send',
        'контакт' => 'bx-envelope',
        'лог на действията' => 'bx-history',
        'категории' => 'bx-layer',
        'индексиране' => 'bx-search-alt',
        'права' => 'bx-key',
        'одит' => 'bx-history',
    ];

    private const BY_LEGACY_CLASS = [
        'fa-file-text-o' => 'bx-file', 'fa-group' => 'bx-group', 'fa-user' => 'bx-user', 'fa-gear' => 'bx-cog', 'fa-cog' => 'bx-cog',
        'fa-cogs' => 'bx-cog', 'fa-language' => 'bx-globe', 'fa-globe' => 'bx-world', 'fa-navicon' => 'bx-menu', 'fa-envelope-square' => 'bx-mail-send',
        'fa-search' => 'bx-search-alt', 'fa-tag' => 'bx-tag', 'fa-cubes' => 'bx-cube', 'fa-barcode' => 'bx-barcode', 'fa-file-photo-o' => 'bx-images',
    ];

    /** @return string име на клас на Boxicons, напр. "bx-cog" (без префикса "bx") */
    public static function resolve(?string $class, string $label): string
    {
        $class = trim((string) $class);
        // "bx-..." и "bxs-..." (плътни) са изборът на администратора в менюто.
        if (preg_match('/^bxs?-[a-z0-9-]+$/', $class) === 1) {
            return $class;
        }

        $label = mb_strtolower($label, 'UTF-8');
        foreach (self::BY_LABEL as $keyword => $icon) {
            if (mb_strpos($label, $keyword) !== false) {
                return $icon;
            }
        }

        return self::BY_LEGACY_CLASS[$class] ?? self::DEFAULT;
    }
}
