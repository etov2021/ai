<?php

declare(strict_types=1);

namespace Ai\Evaluation;

use Ai\Exception\AiException;
use Ai\Security\Policy;
use Ai\Storage\DatabaseInterface;
use Ai\Storage\Sql;

/** Набори, случаи, пускания и резултати. */
final class EvalRepository
{
    public const MAX_CASES_PER_SET = 100;

    /** @param \Closure(): int $clock */
    public function __construct(private DatabaseInterface $db, private Policy $policy, private \Closure $clock)
    {
    }

    /** @return list<array<string, mixed>> */
    public function sets(): array
    {
        return $this->db->fetchAll(
            'SELECT s.*, (SELECT COUNT(*) FROM `AiEvalCases` c WHERE c.`setId` = s.`id`) AS caseCount FROM `AiEvalSets` s ORDER BY s.`name`',
        );
    }

    /** @return array<string, mixed>|null */
    public function findSet(string $code): ?array
    {
        return $this->db->fetchRow('SELECT * FROM `AiEvalSets` WHERE `code` = ?', [$code]);
    }

    /** @return array<string, mixed>|null */
    public function findSetById(int $id): ?array
    {
        return $this->db->fetchRow('SELECT * FROM `AiEvalSets` WHERE `id` = ?', [$id]);
    }

    public function saveSet(string $code, string $name, string $agentCode, ?string $judgeAgent): int
    {
        $this->policy->assertCode($code);
        $this->policy->assertCode($agentCode);
        $name = trim($name);
        $judgeAgent = $judgeAgent === null || $judgeAgent === '' ? null : $judgeAgent;
        if ($judgeAgent !== null) {
            $this->policy->assertCode($judgeAgent);
            if ($judgeAgent === $agentCode) {
                throw new AiException('Съдията трябва да е друг агент: агент не оценява собствените си отговори.');
            }
        }
        if ($name === '' || mb_strlen($name) > 100) {
            throw new AiException('Името е задължително и до 100 знака.');
        }

        $data = ['name' => $name, 'agentCode' => $agentCode, 'judgeAgent' => $judgeAgent, 'updated' => $this->now()];
        $existing = $this->findSet($code);
        if ($existing === null) {
            $data += ['code' => $code, 'created' => $data['updated']];
            $this->db->execute(Sql::insert('AiEvalSets', array_keys($data)), array_values($data));

            return $this->db->lastInsertId();
        }

        $this->db->execute(Sql::update('AiEvalSets', array_keys($data), 'code'), [...array_values($data), $code]);

        return (int) $existing['id'];
    }

    public function deleteSet(string $code): void
    {
        $this->db->execute('DELETE FROM `AiEvalSets` WHERE `code` = ?', [$code]);
    }

    /** @return list<EvalCase> */
    public function cases(int $setId): array
    {
        return array_map(self::case(...), $this->db->fetchAll('SELECT * FROM `AiEvalCases` WHERE `setId` = ? ORDER BY `id`', [$setId]));
    }

    public function findCase(int $id): ?EvalCase
    {
        $row = $this->db->fetchRow('SELECT * FROM `AiEvalCases` WHERE `id` = ?', [$id]);

        return $row === null ? null : self::case($row);
    }

    /**
     * @param array<string, mixed> $rawChecks полетата от формата (виж EvalChecker::normalize)
     * @throws AiException
     */
    public function saveCase(int $setId, ?int $id, string $name, string $input, array $rawChecks): int
    {
        $name = trim($name);
        $input = trim($input);
        if ($name === '' || mb_strlen($name) > 100) {
            throw new AiException('Името е задължително и до 100 знака.');
        }
        if ($input === '' || mb_strlen($input) > 5000) {
            throw new AiException('Въпросът е задължителен и до 5000 знака.');
        }
        if ($this->findSetById($setId) === null) {
            throw new AiException('Наборът не е намерен.');
        }

        try {
            $checks = EvalChecker::normalize($rawChecks);
        } catch (\InvalidArgumentException $e) {
            throw new AiException($e->getMessage());
        }
        if (!EvalChecker::hasAny($checks)) {
            throw new AiException('Добавете поне една проверка: иначе случаят винаги минава.');
        }

        $json = json_encode($checks, JSON_UNESCAPED_UNICODE);
        if ($id === null) {
            $count = (int) ($this->db->fetchRow('SELECT COUNT(*) AS n FROM `AiEvalCases` WHERE `setId` = ?', [$setId])['n'] ?? 0);
            if ($count >= self::MAX_CASES_PER_SET) {
                throw new AiException(sprintf('Най-много %d случая в набор.', self::MAX_CASES_PER_SET));
            }
            $data = ['setId' => $setId, 'name' => $name, 'input' => $input, 'checks' => $json, 'created' => $this->now()];
            $this->db->execute(Sql::insert('AiEvalCases', array_keys($data)), array_values($data));

            return $this->db->lastInsertId();
        }

        // setId е в условието: случай от друг набор не се пипа през чужд адрес.
        $changed = $this->db->execute('UPDATE `AiEvalCases` SET `name` = ?, `input` = ?, `checks` = ? WHERE `id` = ? AND `setId` = ?', [$name, $input, $json, $id, $setId]);
        if ($changed === 0 && $this->findCase($id) === null) {
            throw new AiException('Случаят не е намерен.');
        }

        return $id;
    }

    public function deleteCase(int $id, int $setId): void
    {
        $this->db->execute('DELETE FROM `AiEvalCases` WHERE `id` = ? AND `setId` = ?', [$id, $setId]);
    }

    public function createRun(int $setId, string $agentCode, string $label, ?int $modelId, ?string $systemPrompt, ?int $userId, int $caseCount): int
    {
        $data = [
            'setId' => $setId, 'agentCode' => $agentCode, 'label' => mb_substr(trim($label), 0, 150),
            'modelId' => $modelId, 'systemPrompt' => $systemPrompt === null || trim($systemPrompt) === '' ? null : $systemPrompt,
            'caseCount' => $caseCount, 'status' => 'running', 'userId' => $userId, 'created' => $this->now(),
        ];
        $this->db->execute(Sql::insert('AiEvalRuns', array_keys($data)), array_values($data));

        return $this->db->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findRun(int $id): ?array
    {
        return $this->db->fetchRow('SELECT * FROM `AiEvalRuns` WHERE `id` = ?', [$id]);
    }

    /** @return list<array<string, mixed>> */
    public function runs(int $setId, int $limit = 30): array
    {
        return $this->db->fetchAll(
            'SELECT `id`, `label`, `agentCode`, `modelId`, `caseCount`, `status`, `passed`, `errors`, `inputTokens`, `outputTokens`, `cost`, `durationMs`, `created`, `finished`'
            . ' FROM `AiEvalRuns` WHERE `setId` = ? ORDER BY `id` DESC LIMIT ' . max(1, min($limit, 100)),
            [$setId],
        );
    }

    /**
     * Един резултат на случай; повторен запис (повторена задача) се пренебрегва.
     *
     * @param list<string> $failures
     */
    public function addResult(int $runId, int $caseId, string $caseName, bool $passed, ?string $error, array $failures, string $answer, int $inputTokens, int $outputTokens, float $cost, int $durationMs): bool
    {
        if ($this->db->fetchRow('SELECT `runId` FROM `AiEvalResults` WHERE `runId` = ? AND `caseId` = ?', [$runId, $caseId]) !== null) {
            return false;
        }

        $data = [
            'runId' => $runId, 'caseId' => $caseId, 'caseName' => mb_substr($caseName, 0, 100), 'passed' => $passed ? 1 : 0,
            'error' => $error === null ? null : mb_substr($error, 0, 500),
            'failures' => $failures === [] ? null : json_encode($failures, JSON_UNESCAPED_UNICODE),
            'answer' => mb_substr($answer, 0, 4000), 'inputTokens' => $inputTokens, 'outputTokens' => $outputTokens,
            'cost' => round($cost, 6), 'durationMs' => $durationMs, 'created' => $this->now(),
        ];
        $this->db->execute(Sql::insert('AiEvalResults', array_keys($data)), array_values($data));

        return true;
    }

    /** Когато са налични резултатите на всички случаи, пускането се затваря със събраните суми. Безопасно е да се вика повторно. */
    public function finalizeIfComplete(int $runId): bool
    {
        $run = $this->findRun($runId);
        if ($run === null || $run['status'] !== 'running') {
            return false;
        }

        $sum = $this->db->fetchRow(
            'SELECT COUNT(*) AS n, COALESCE(SUM(`passed`), 0) AS passed, COALESCE(SUM(CASE WHEN `error` IS NOT NULL THEN 1 ELSE 0 END), 0) AS errors,'
            . ' COALESCE(SUM(`inputTokens`), 0) AS i, COALESCE(SUM(`outputTokens`), 0) AS o, COALESCE(SUM(`cost`), 0) AS cost, COALESCE(SUM(`durationMs`), 0) AS ms'
            . ' FROM `AiEvalResults` WHERE `runId` = ?',
            [$runId],
        );
        if ($sum === null || (int) $sum['n'] < (int) $run['caseCount']) {
            return false;
        }

        return $this->db->execute(
            'UPDATE `AiEvalRuns` SET `status` = \'done\', `passed` = ?, `errors` = ?, `inputTokens` = ?, `outputTokens` = ?, `cost` = ?, `durationMs` = ?, `finished` = ? WHERE `id` = ? AND `status` = \'running\'',
            [(int) $sum['passed'], (int) $sum['errors'], (int) $sum['i'], (int) $sum['o'], round((float) $sum['cost'], 6), (int) $sum['ms'], $this->now(), $runId],
        ) === 1;
    }

    /** @return list<array<string, mixed>> */
    public function results(int $runId): array
    {
        return $this->db->fetchAll('SELECT * FROM `AiEvalResults` WHERE `runId` = ? ORDER BY `caseId`', [$runId]);
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s', ($this->clock)());
    }

    /** @param array<string, mixed> $row */
    private static function case(array $row): EvalCase
    {
        $checks = json_decode((string) $row['checks'], true);

        return new EvalCase((int) $row['id'], (int) $row['setId'], (string) $row['name'], (string) $row['input'], is_array($checks) ? $checks : []);
    }
}
