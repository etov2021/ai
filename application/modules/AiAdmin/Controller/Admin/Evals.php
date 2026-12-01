<?php

namespace AiAdmin\Controller\Admin;

use Ai\Exception\AiException;
use AiAdmin\Service\BaseController;
use Micro\Exception\Exception as CoreException;
use Micro\Form\Form;

/**
 * Оценка на агентите: набори от случаи с проверки, пускане върху текущ или подменен модел/инструкции, сравнение на пусканията.
 * Случаите се изпълняват от работника на опашката (cronjobs/jobs-run.php), затова той трябва да е в cron.
 */
class Evals extends BaseController
{
    public function indexAction()
    {
        $sets = null;
        try {
            $sets = $this->ai()->evalRepository()->sets();
        } catch (\Throwable) {
        }

        return [
            'form' => new Form($this->formPath('knowledge')),
            'ready' => $sets !== null,
            'rows' => array_map(fn (array $s): array => $s + ['url' => $this->url('evals', 'view', (string) $s['code'])], $sets ?? []),
            'agents' => $this->agentOptions(),
            'saveUrl' => $this->url('evals', 'saveSet'),
            'homeUrl' => $this->url('index'),
        ];
    }

    public function viewAction()
    {
        $repo = $this->ai()->evalRepository();
        $set = $repo->findSet((string) $this->request->getParam('id', ''));
        if ($set === null) {
            throw new CoreException('Наборът не е намерен', 404);
        }

        $code = (string) $set['code'];
        $runs = $repo->runs((int) $set['id']);

        return [
            'form' => new Form($this->formPath('knowledge')),
            'set' => $set,
            'cases' => array_map(fn ($c): array => ['item' => $c, 'edit' => $this->url('evals', 'case', $code, ['case' => $c->id])], $repo->cases((int) $set['id'])),
            'runs' => array_map(fn (array $r): array => $r + ['url' => $this->url('evals', 'run', (string) $r['id'])], $runs),
            'agents' => $this->agentOptions(),
            'models' => $this->safely(fn () => $this->ai()->models()->options()),
            'saveUrl' => $this->url('evals', 'saveSet'),
            'deleteSetUrl' => $this->url('evals', 'deleteSet'),
            'deleteCaseUrl' => $this->url('evals', 'deleteCase'),
            'startUrl' => $this->url('evals', 'start'),
            'addCaseUrl' => $this->url('evals', 'case', $code),
            'compareUrl' => $this->url('evals', 'compare'),
            'listUrl' => $this->url('evals'),
        ];
    }

    public function saveSetAction()
    {
        $post = $this->post();
        if (!$this->request->isPost() || !(new Form($this->formPath('knowledge')))->isValid($post)) {
            return $this->redirect($this->url('evals'));
        }

        $code = (string) ($post['code'] ?? '');
        try {
            $judge = (string) ($post['judge'] ?? '');
            if ($judge !== '' && !array_key_exists($judge, $this->agentOptions())) {
                throw new AiException('Изберете агент съдия от списъка.');
            }
            $this->ai()->evalRepository()->saveSet($code, (string) ($post['name'] ?? ''), $this->agentCode($post), $judge);
        } catch (AiException $e) {
            return $this->redirect($this->url('evals'), $e->getMessage(), 'danger');
        }

        return $this->redirect($this->url('evals', 'view', $code), 'Наборът е записан.');
    }

    public function deleteSetAction()
    {
        $post = $this->post();
        if ($this->request->isPost() && (new Form($this->formPath('knowledge')))->isValid($post) && is_string($post['code'] ?? null)) {
            $this->ai()->evalRepository()->deleteSet($post['code']);

            return $this->redirect($this->url('evals'), 'Наборът е изтрит заедно със случаите и пусканията му.');
        }

        return $this->redirect($this->url('evals'));
    }

    public function caseAction()
    {
        $repo = $this->ai()->evalRepository();
        $set = $repo->findSet((string) $this->request->getParam('id', ''));
        if ($set === null) {
            throw new CoreException('Наборът не е намерен', 404);
        }

        $code = (string) $set['code'];
        $caseId = (int) $this->request->getParam('case', 0);
        $case = $caseId > 0 ? $repo->findCase($caseId) : null;
        if ($caseId > 0 && ($case === null || $case->setId !== (int) $set['id'])) {
            throw new CoreException('Случаят не е намерен', 404);
        }

        $view = [
            'name' => $case->name ?? '', 'input' => $case->input ?? '',
            'contains' => implode("\n", $case->checks['contains'] ?? []), 'not_contains' => implode("\n", $case->checks['not_contains'] ?? []),
            'regex' => (string) ($case->checks['regex'] ?? ''), 'max_chars' => isset($case->checks['max_chars']) ? (string) $case->checks['max_chars'] : '',
            'judge' => (string) ($case->checks['judge'] ?? ''),
        ];

        if ($this->request->isPost()) {
            $post = $this->post();
            if (isset($post['btnBack'])) {
                return $this->redirect($this->url('evals', 'view', $code));
            }

            if ((new Form($this->formPath('knowledge')))->isValid($post)) {
                $view = array_intersect_key($post, $view) + $view;
                try {
                    $repo->saveCase((int) $set['id'], $case?->id, (string) ($post['name'] ?? ''), (string) ($post['input'] ?? ''), $post);

                    return $this->redirect($this->url('evals', 'view', $code), 'Случаят е записан.');
                } catch (AiException $e) {
                    flash()->setMessage($e->getMessage(), 'danger');
                }
            }
        }

        return ['form' => new Form($this->formPath('knowledge')), 'set' => $set, 'case' => $case, 'v' => $view, 'hasJudge' => !empty($set['judgeAgent'])];
    }

    public function deleteCaseAction()
    {
        $post = $this->post();
        $set = is_string($post['code'] ?? null) ? $this->ai()->evalRepository()->findSet($post['code']) : null;

        if ($set !== null && $this->request->isPost() && (new Form($this->formPath('knowledge')))->isValid($post) && ctype_digit((string) ($post['caseId'] ?? ''))) {
            $this->ai()->evalRepository()->deleteCase((int) $post['caseId'], (int) $set['id']);

            return $this->redirect($this->url('evals', 'view', (string) $set['code']), 'Случаят е изтрит.');
        }

        return $this->redirect($this->url('evals'));
    }

    public function startAction()
    {
        $post = $this->post();
        $code = (string) ($post['code'] ?? '');
        if (!$this->request->isPost() || !(new Form($this->formPath('knowledge')))->isValid($post)) {
            return $this->redirect($this->url('evals'));
        }

        try {
            $set = $this->ai()->evalRepository()->findSet($code) ?? throw new AiException('Наборът не е намерен.');
            if (!$this->ai()->access()->canRunAgent((string) $set['agentCode'], $this->userId())) {
                throw new AiException('Нямате право да ползвате агента на този набор.');
            }

            $model = (string) ($post['runModel'] ?? '');
            if ($model !== '' && (!ctype_digit($model) || !array_key_exists((int) $model, $this->ai()->models()->options()))) {
                throw new AiException('Изберете модел от списъка.');
            }

            $runId = $this->ai()->evals()->start($code, (string) ($post['runLabel'] ?? ''), $model === '' ? null : (int) $model, (string) ($post['runPrompt'] ?? ''), $this->userId());
        } catch (AiException $e) {
            return $this->redirect($this->url('evals', 'view', $code), $e->getMessage(), 'danger');
        }

        return $this->redirect($this->url('evals', 'run', (string) $runId), 'Пускането е започнато. Случаите се изпълняват от работника на опашката.');
    }

    public function runAction()
    {
        $repo = $this->ai()->evalRepository();
        $run = $repo->findRun((int) $this->request->getParam('id', 0));
        if ($run === null) {
            throw new CoreException('Пускането не е намерено', 404);
        }
        $set = $repo->findSetById((int) $run['setId']);

        $results = array_map(static function (array $r): array {
            $failures = json_decode((string) $r['failures'], true);

            return $r + ['failureList' => is_array($failures) ? $failures : []];
        }, $repo->results((int) $run['id']));

        return [
            'run' => $run,
            'set' => $set,
            'results' => $results,
            'refreshUrl' => $this->url('evals', 'run', (string) $run['id']),
            'setUrl' => $set === null ? $this->url('evals') : $this->url('evals', 'view', (string) $set['code']),
        ];
    }

    public function compareAction()
    {
        $repo = $this->ai()->evalRepository();
        $a = $repo->findRun((int) $this->request->getParam('a', 0));
        $b = $repo->findRun((int) $this->request->getParam('b', 0));
        if ($a === null || $b === null || $a['setId'] !== $b['setId']) {
            return $this->redirect($this->url('evals'), 'Изберете две пускания на един и същи набор.', 'warning');
        }

        $byCase = static function (array $results): array {
            $map = [];
            foreach ($results as $r) {
                $map[(int) $r['caseId']] = $r;
            }

            return $map;
        };
        $ra = $byCase($repo->results((int) $a['id']));
        $rb = $byCase($repo->results((int) $b['id']));

        $rows = [];
        foreach (array_unique([...array_keys($ra), ...array_keys($rb)]) as $caseId) {
            $x = $ra[$caseId] ?? null;
            $y = $rb[$caseId] ?? null;
            $rows[] = [
                'name' => (string) (($x ?? $y)['caseName'] ?? $caseId), 'a' => $x, 'b' => $y,
                'changed' => ($x['passed'] ?? null) !== ($y['passed'] ?? null),
            ];
        }
        usort($rows, static fn (array $p, array $q): int => [$q['changed'], $p['name']] <=> [$p['changed'], $q['name']]);

        $set = $repo->findSetById((int) $a['setId']);

        return ['a' => $a, 'b' => $b, 'rows' => $rows, 'setUrl' => $set === null ? $this->url('evals') : $this->url('evals', 'view', (string) $set['code']), 'set' => $set];
    }
}
