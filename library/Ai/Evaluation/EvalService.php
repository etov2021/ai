<?php

declare(strict_types=1);

namespace Ai\Evaluation;

use Ai\Agent\AgentService;
use Ai\Agent\RunStatus;
use Ai\Audit\AuditLog;
use Ai\Exception\AiException;
use Ai\Job\JobRepository;
use Ai\Security\Redactor;

/** Пуска набор от случаи върху агент (текущ или с подменен модел/инструкции) през опашката със задачи. */
final class EvalService
{
    public const JOB_TYPE = 'eval_case';

    public function __construct(
        private EvalRepository $evals,
        private AgentService $agents,
        private EvalJudge $judge,
        private JobRepository $jobs,
        private ?AuditLog $audit = null,
    ) {
    }

    /**
     * Създава пускане и по една задача на случай; изпълнява ги работникът (cronjobs/jobs-run.php).
     *
     * @return int номер на пускането
     * @throws AiException
     */
    public function start(string $setCode, string $label, ?int $modelId, ?string $systemPrompt, ?int $userId): int
    {
        $set = $this->evals->findSet($setCode) ?? throw new AiException('Наборът не е намерен.');
        $cases = $this->evals->cases((int) $set['id']);
        if ($cases === []) {
            throw new AiException('Наборът няма случаи.');
        }
        if ($systemPrompt !== null && mb_strlen($systemPrompt) > 20000) {
            throw new AiException('Инструкциите са до 20000 знака.');
        }

        $label = trim($label) !== '' ? trim($label) : ($modelId === null && trim((string) $systemPrompt) === '' ? 'Текущи настройки' : 'Подменени настройки');
        $runId = $this->evals->createRun((int) $set['id'], (string) $set['agentCode'], $label, $modelId, $systemPrompt, $userId, count($cases));

        // Без повторни опити: грешката е резултат на случая, а не повод за второ харчене.
        foreach ($cases as $case) {
            $this->jobs->enqueue(self::JOB_TYPE, ['run' => $runId, 'case' => $case->id], $userId, null, 0, 1);
        }

        $this->audit?->record('eval.start', 'eval_run', (string) $runId, ['set' => $setCode, 'agent' => $set['agentCode'], 'cases' => count($cases), 'modelId' => $modelId, 'promptOverride' => trim((string) $systemPrompt) !== '']);

        return $runId;
    }

    /** Изпълнява един случай и записва резултата. Грешката на агента е неуспешен случай, не изключение. */
    public function runCase(int $runId, int $caseId, ?int $userId): string
    {
        $run = $this->evals->findRun($runId);
        if ($run === null || $run['status'] !== 'running') {
            return 'Пускането не е активно.';
        }

        $case = $this->evals->findCase($caseId);
        if ($case === null) {
            $this->evals->addResult($runId, $caseId, '(изтрит случай)', false, 'Случаят е изтрит след старта.', [], '', 0, 0, 0.0, 0);
            $this->evals->finalizeIfComplete($runId);

            return 'Случаят е изтрит.';
        }

        $set = $this->evals->findSetById((int) $run['setId']);
        $inTokens = $outTokens = 0;
        $cost = 0.0;
        $answer = '';
        $error = null;
        $failures = [];
        $started = microtime(true);

        try {
            $result = $this->agents->runVariant(
                (string) $run['agentCode'],
                $run['modelId'] === null ? null : (int) $run['modelId'],
                $run['systemPrompt'] === null ? null : (string) $run['systemPrompt'],
                $case->input,
                $userId,
            );
            $inTokens = $result->usage->inputTokens;
            $outTokens = $result->usage->outputTokens;
            $cost = $result->cost;
            $answer = (string) $result->content;

            if ($result->status !== RunStatus::Completed) {
                $error = 'Агентът не завърши (' . $result->status->value . ').';
            } else {
                $failures = EvalChecker::check($case->checks, $answer);

                $criterion = (string) ($case->checks['judge'] ?? '');
                if ($criterion !== '') {
                    $judgeAgent = (string) ($set['judgeAgent'] ?? '');
                    if ($judgeAgent === '') {
                        $failures[] = 'Има критерий за съдия, но наборът няма агент съдия.';
                    } else {
                        $verdict = $this->judge->judge($judgeAgent, $criterion, $case->input, $answer, $userId);
                        $inTokens += $verdict['inputTokens'];
                        $outTokens += $verdict['outputTokens'];
                        $cost += $verdict['cost'];
                        if (!$verdict['pass']) {
                            $failures[] = 'Съдия: ' . ($verdict['reason'] !== '' ? $verdict['reason'] : 'не отговаря на критерия');
                        }
                    }
                }
            }
        } catch (AiException $e) {
            $error = Redactor::redact($e->getMessage(), 500);
        }

        $passed = $error === null && $failures === [];
        $this->evals->addResult($runId, $caseId, $case->name, $passed, $error, $failures, $answer, $inTokens, $outTokens, $cost, (int) round((microtime(true) - $started) * 1000));
        $this->evals->finalizeIfComplete($runId);

        return $case->name . ': ' . ($passed ? 'мина' : ($error !== null ? 'грешка' : 'не мина'));
    }
}
