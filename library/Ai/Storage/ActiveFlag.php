<?php

declare(strict_types=1);

namespace Ai\Storage;

use Ai\Exception\AiException;

/** Включване и изключване на запис от списък (плъзгащият бутон "Статус"), без да се минава през пълната форма. */
final class ActiveFlag
{
    // Таблиците и колоните са фиксирани тук: от потребителя идва само видът и ключът, и то като параметър.
    private const TARGETS = [
        'agents' => ['AiAgents', 'code'],
        'providers' => ['AiProviders', 'code'],
        'models' => ['AiModels', 'id'],
        'tools' => ['AiTools', 'code'],
        'workflows' => ['AiWorkflows', 'code'],
        'skills' => ['AiSkills', 'code'],
        'budgets' => ['AiBudgets', 'id'],
    ];

    /** @param \Closure(): int $clock */
    public function __construct(private DatabaseInterface $db, private \Closure $clock)
    {
    }

    public static function supports(string $kind): bool
    {
        return isset(self::TARGETS[$kind]);
    }

    /** @throws AiException ако видът е непознат или записът не съществува */
    public function set(string $kind, string $key, bool $active): void
    {
        [$table, $column] = self::TARGETS[$kind] ?? throw new AiException('Непознат вид запис.');

        if ($this->db->fetchRow(sprintf('SELECT `%s` FROM `%s` WHERE `%s` = ?', $column, $table, $column), [$key]) === null) {
            throw new AiException('Записът не е намерен.');
        }

        $this->db->execute(
            sprintf('UPDATE `%s` SET `active` = ?, `updated` = ? WHERE `%s` = ?', $table, $column, $column),
            [$active ? 1 : 0, date('Y-m-d H:i:s', ($this->clock)()), $key],
        );
    }
}
