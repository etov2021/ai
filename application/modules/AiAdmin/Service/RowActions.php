<?php

namespace AiAdmin\Service;

/** Бутони за действия в редовете на списъците (един и същ вид навсякъде). */
final class RowActions
{
    public static function edit(string $url): string
    {
        return self::link($url, 'Редактиране', 'bx-edit', 'btn-primary');
    }

    /** @param string $icon клас на Boxicons, напр. "bx-play" */
    public static function link(string $url, string $label, string $icon, string $style = 'btn-default'): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        return '<a class="btn ' . $e($style) . ' btn-sm mx-act" href="' . $e($url) . '" title="' . $e($label) . '"><i class="bx ' . $e($icon) . '"></i><span>' . $e($label) . '</span></a>';
    }

    /** Само икона (с подсказка), за тесни редове. $extraClass е за връзки, които друг скрипт хваща по клас (напр. "remove"). */
    public static function icon(string $url, string $label, string $icon, string $style = 'btn-default', string $extraClass = ''): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        return '<a class="btn ' . $e($style) . ' btn-sm mx-act mx-act-icon' . ($extraClass === '' ? '' : ' ' . $e($extraClass)) . '" href="' . $e($url)
            . '" title="' . $e($label) . '" aria-label="' . $e($label) . '"><i class="bx ' . $e($icon) . '"></i></a>';
    }
}
