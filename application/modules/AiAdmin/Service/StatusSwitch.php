<?php

namespace AiAdmin\Service;

/** Плъзгащ бутон за статус в списък; смяната се прави с AJAX от admin/js/modern.js през контролера Toggle. */
final class StatusSwitch
{
    private static ?string $url = null;

    /**
     * @param string $kind вид запис (виж Controller\Admin\Toggle)
     * Страницата трябва да съдържа CSRF поле (input name="csrf") от форма, която не е показвана втори път: всяко показване сменя токена.
     */
    public static function render(string $kind, string|int $key, bool $active, string $title = 'Включено / изключено'): string
    {
        self::$url ??= route_reset('admin', ['module' => 'ai-admin', 'controller' => 'toggle', 'action' => 'index', 'id' => null]);
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        return '<label class="mx-switch" title="' . $e($title) . '"><input type="checkbox" role="switch" aria-label="' . $e($title)
            . '" data-mx-toggle="' . $e($kind) . '" data-mx-key="' . $e((string) $key) . '" data-mx-url="' . $e(self::$url) . '"'
            . ($active ? ' checked' : '') . '><span class="mx-switch-track"></span></label>';
    }

    /** Скрито CSRF поле за страници без форма. */
    public static function token(object $form): string
    {
        return '<div hidden>' . $form->csrf . '</div>';
    }
}
