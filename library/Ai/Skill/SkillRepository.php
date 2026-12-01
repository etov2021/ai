<?php

declare(strict_types=1);

namespace Ai\Skill;

use Ai\Exception\AiException;
use Ai\Security\Policy;
use Ai\Storage\DatabaseInterface;
use Ai\Storage\Sql;

/** Умения и връзката им с агентите (по модела на AiAgentTools). */
final class SkillRepository
{
    private const MAX_INSTRUCTIONS = 20000;

    public function __construct(private DatabaseInterface $db, private Policy $policy)
    {
    }

    /** @return list<SkillRecord> */
    public function all(): array
    {
        return array_map(self::record(...), $this->db->fetchAll('SELECT * FROM `AiSkills` ORDER BY `code`'));
    }

    public function findByCode(string $code): ?SkillRecord
    {
        $row = $this->db->fetchRow('SELECT * FROM `AiSkills` WHERE `code` = ?', [$code]);

        return $row === null ? null : self::record($row);
    }

    /** @param ?string $source откъде е импортирано (адрес); null не пипа вече записания източник */
    public function save(string $code, string $name, string $description, string $instructions, bool $active, ?string $source = null): SkillRecord
    {
        $this->policy->assertCode($code);
        $name = trim($name);
        $description = trim(preg_replace('/\s+/u', ' ', $description) ?? '');
        $instructions = trim($instructions);

        if ($name === '' || mb_strlen($name) > 100) {
            throw new AiException('Името е задължително и до 100 знака.');
        }
        if ($description === '' || mb_strlen($description) > 300) {
            throw new AiException('Описанието е задължително и до 300 знака: по него агентът решава кога да ползва умението.');
        }
        if ($instructions === '' || mb_strlen($instructions) > self::MAX_INSTRUCTIONS) {
            throw new AiException(sprintf('Инструкциите са задължителни и до %d знака.', self::MAX_INSTRUCTIONS));
        }

        $data = ['name' => $name, 'description' => $description, 'instructions' => $instructions, 'active' => $active ? 1 : 0, 'updated' => date('Y-m-d H:i:s')];
        // Колоната идва с миграция 022: без източник тя не се споменава, та ръчното записване работи и преди нея.
        if ($source !== null) {
            $data['source'] = mb_substr($source, 0, 500);
        }

        if ($this->findByCode($code) === null) {
            $data += ['code' => $code, 'created' => $data['updated']];
            $this->db->execute(Sql::insert('AiSkills', array_keys($data)), array_values($data));
        } else {
            $this->db->execute(Sql::update('AiSkills', array_keys($data), 'code'), [...array_values($data), $code]);
        }

        return $this->findByCode($code) ?? throw new AiException('Записът не може да бъде прочетен.');
    }

    public function delete(string $code): void
    {
        $this->db->execute('DELETE FROM `AiSkills` WHERE `code` = ?', [$code]);
    }

    /**
     * Само активните: изключено умение изчезва от агентите, без да се редактират.
     *
     * @return list<SkillRecord>
     */
    public function forAgent(int $agentId): array
    {
        return array_map(self::record(...), $this->db->fetchAll(
            'SELECT s.* FROM `AiAgentSkills` x INNER JOIN `AiSkills` s ON s.`id` = x.`skillId` WHERE x.`agentId` = ? AND s.`active` = 1 ORDER BY s.`code`',
            [$agentId],
        ));
    }

    /** @return list<string> всички назначени кодове, и на неактивните (за редакция на агента) */
    public function codesForAgent(int $agentId): array
    {
        return array_map(
            static fn (array $r): string => (string) $r['code'],
            $this->db->fetchAll('SELECT s.`code` FROM `AiAgentSkills` x INNER JOIN `AiSkills` s ON s.`id` = x.`skillId` WHERE x.`agentId` = ? ORDER BY s.`code`', [$agentId]),
        );
    }

    /**
     * @param list<string> $codes
     * @throws AiException
     */
    public function setForAgent(int $agentId, array $codes): void
    {
        $ids = [];
        foreach (array_unique($codes) as $code) {
            $skill = $this->db->fetchRow('SELECT `id` FROM `AiSkills` WHERE `code` = ?', [$code]);
            if ($skill === null) {
                throw new AiException(sprintf('Умението "%s" не съществува.', $code));
            }
            $ids[] = (int) $skill['id'];
        }

        $this->db->execute('DELETE FROM `AiAgentSkills` WHERE `agentId` = ?', [$agentId]);
        foreach ($ids as $id) {
            $this->db->execute('INSERT INTO `AiAgentSkills` (`agentId`, `skillId`) VALUES (?, ?)', [$agentId, $id]);
        }
    }

    /** @param array<string, mixed> $row */
    private static function record(array $row): SkillRecord
    {
        $source = isset($row['source']) ? (string) $row['source'] : null;

        return new SkillRecord((int) $row['id'], (string) $row['code'], (string) $row['name'], (string) $row['description'], (string) $row['instructions'], (bool) $row['active'], $source);
    }
}
