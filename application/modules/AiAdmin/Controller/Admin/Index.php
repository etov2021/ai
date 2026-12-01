<?php

namespace AiAdmin\Controller\Admin;

use Ai\Exception\AiException;
use Ai\Security\KeyVault;
use AiAdmin\Service\BaseController;

class Index extends BaseController
{
    private const SECTIONS = [
        ['providers', 'Доставчици', 'API ключове и адреси на LLM доставчиците'],
        ['models', 'Модели', 'Модели и цени за 1 млн. токена'],
        ['agents', 'Агенти', 'Инструкции, модел, инструменти и ограничения'],
        ['tools', 'Инструменти', 'Контролирани външни API-та за агентите'],
        ['skills', 'Умения (skills)', 'Преизползваеми инструкции, които агентът зарежда при нужда'],
        ['workflows', 'Работни потоци', 'Вериги от агенти: стъпки, маршрутизация, цикъл оценка-подобрение'],
        ['gmail', 'Gmail', 'Свързване на пощенски акаунт (само четене) за агентите'],
        ['mail', 'Получена поща', 'Нови писма и анализ от агент (известия)'],
        ['documents', 'Документи', 'Обобщение и извличане на данни от PDF, DOCX, XLSX'],
        ['knowledge', 'Библиотека с документи', 'Много документи за търсене и анализ от агентите'],
        ['calendar', 'Календар', 'Събития от Google Calendar и потвърждение на предложени събития'],
        ['mcp', 'MCP сървъри', 'Външни инструменти през Model Context Protocol (само от списък)'],
        ['mcp-access', 'MCP достъп', 'Токени за външни клиенти (Claude Desktop, VS Code) към документите и агентите'],
        ['budgets', 'Лимити и бюджети', 'Заявки в минута и разходи по обхват'],
        ['access', 'Права', 'Кои групи потребители могат да ползват кой агент и инструмент'],
        ['jobs', 'Задачи', 'Опашка за фонови задачи: състояние, повторни опити, ръчно пускане'],
        ['automations', 'Автоматизации', 'Агент или работен поток по разписание, без нови скриптове'],
        ['audit', 'Одит', 'Кой, какво и кога е правил: промени, агенти, MCP, откази'],
        ['usage', 'Използване и логове', 'Токени, разходи, грешки и време'],
        ['evals', 'Оценка на агентите', 'Тестови набори, сравнение на модели и инструкции преди промяна'],
        ['chat', 'Тестов чат', 'Разговор с агент от админа'],
        ['design', 'UI дизайнер', 'HTML/CSS макети по зададени параметри, преглед, копиране и версии'],
        ['design-templates', 'Шаблони за сайта', 'Библиотека с шаблони (код, zip пакет, адрес) и layout-и за frontend'],
    ];

    // Подредба на таблото: група => [заглавие, кодове на разделите]. Раздел извън списъка отива в последната група.
    private const GROUPS = [
        ['Агенти и знания', ['providers', 'models', 'agents', 'tools', 'skills', 'knowledge', 'documents', 'mcp']],
        ['Работа и автоматизация', ['workflows', 'jobs', 'automations', 'chat', 'gmail', 'mail', 'calendar', 'design', 'design-templates']],
        ['Контрол и сигурност', ['budgets', 'usage', 'access', 'audit', 'evals', 'mcp-access']],
    ];

    private const ICONS = [
        'providers' => 'fa-plug', 'models' => 'fa-cubes', 'agents' => 'fa-robot', 'tools' => 'fa-wrench', 'skills' => 'fa-graduation-cap',
        'workflows' => 'fa-sitemap', 'gmail' => 'fa-envelope', 'mail' => 'fa-inbox', 'documents' => 'fa-file-alt', 'knowledge' => 'fa-book',
        'calendar' => 'fa-calendar-alt', 'mcp' => 'fa-server', 'mcp-access' => 'fa-key', 'budgets' => 'fa-tachometer-alt', 'access' => 'fa-lock',
        'jobs' => 'fa-tasks', 'automations' => 'fa-clock', 'audit' => 'fa-history', 'usage' => 'fa-chart-bar', 'evals' => 'fa-clipboard-check',
        'chat' => 'fa-comments', 'design' => 'fa-magic', 'design-templates' => 'fa-paint-brush',
    ];

    public function indexAction()
    {
        $keyReady = true;
        try {
            KeyVault::fromEnv();
        } catch (AiException $e) {
            $keyReady = false;
        }

        $today = date('Y-m-d');
        $usage = $this->ai()->usage();

        return [
            'keyReady' => $keyReady,
            'costToday' => $this->safely(fn () => $usage->spent('global', '', $today, $today), 0.0),
            'costMonth' => $this->safely(fn () => $usage->spent('global', '', date('Y-m-01'), $today), 0.0),
            'sections' => array_map(fn (array $s): array => ['title' => $s[1], 'text' => $s[2], 'url' => $this->url($s[0])], self::SECTIONS),
            'groups' => $this->groups(),
            'agentsReady' => $this->safely(fn () => count(array_filter($this->ai()->agents()->all(), static fn ($a): bool => $a->runnable)), 0),
            'jobCounts' => $this->jobCounts(),
            'overview' => $this->safely(fn () => $this->usageOverview(), null),
        ];
    }

    /** @return array<string, mixed> */
    private function usageOverview(): array
    {
        $usage = $this->ai()->usage();
        $today = date('Y-m-d');
        $from30 = date('Y-m-d', strtotime('-29 days'));
        $from7 = date('Y-m-d', strtotime('-6 days'));
        $monthStart = date('Y-m-01');

        $daily = $usage->daily('global', '', $from30, $today);
        $series = [];
        for ($i = 29; $i >= 0; $i--) {
            $day = date('Y-m-d', strtotime('-' . $i . ' days'));
            $series[] = ['day' => $day] + ($daily[$day] ?? ['requests' => 0, 'tokens' => 0, 'cost' => 0.0]);
        }
        $sum = static function (string $fromDay) use ($series): array {
            $total = ['requests' => 0, 'tokens' => 0, 'cost' => 0.0];
            foreach ($series as $row) {
                if ($row['day'] >= $fromDay) {
                    $total['requests'] += $row['requests'];
                    $total['tokens'] += $row['tokens'];
                    $total['cost'] += $row['cost'];
                }
            }

            return $total;
        };

        $agentNames = [];
        foreach ($this->ai()->agents()->all() as $agent) {
            $agentNames[(string) $agent->id] = $agent->name !== '' ? $agent->name : $agent->code;
        }
        $topAgents = array_map(
            static fn (array $r): array => $r + ['label' => $agentNames[$r['key']] ?? ('#' . $r['key'])],
            array_slice($usage->byScope('agent', $monthStart, $today), 0, 5),
        );

        // Само глобалното правило: то е общата граница на разхода, а правилата по агент са по-тесни.
        $budget = null;
        foreach ($this->ai()->budgets()->all() as $rule) {
            if ($rule['scope'] === 'global' && (int) $rule['active'] === 1) {
                $budget = [
                    'daily' => $rule['dailyLimit'] !== null ? (float) $rule['dailyLimit'] : null,
                    'monthly' => $rule['monthlyLimit'] !== null ? (float) $rule['monthlyLimit'] : null,
                    'warn' => (int) $rule['warnPercent'],
                    'spentDay' => $sum($today)['cost'],
                    'spentMonth' => $usage->spent('global', '', $monthStart, $today),
                ];
                break;
            }
        }

        $denied = fn (string $fromDay): int => $this->ai()->audit()->count(['action' => 'agent.run', 'result' => 'denied', 'from' => $fromDay]);

        return [
            'periods' => ['today' => $sum($today), 'week' => $sum($from7), 'month30' => $sum($from30)],
            'series' => $series,
            'topAgents' => $topAgents,
            'topModels' => $usage->byModel($monthStart, $today, 5),
            'budget' => $budget,
            'deniedToday' => $this->safely(fn () => $denied($today), 0),
            'deniedWeek' => $this->safely(fn () => $denied($from7), 0),
            'urls' => ['usage' => $this->url('usage'), 'budgets' => $this->url('budgets'), 'audit' => $this->url('audit')],
        ];
    }

    /** @return list<array{title: string, tiles: list<array{title: string, text: string, url: string, icon: string}>}> */
    private function groups(): array
    {
        $byCode = [];
        foreach (self::SECTIONS as $s) {
            $byCode[$s[0]] = ['title' => $s[1], 'text' => $s[2], 'url' => $this->url($s[0]), 'icon' => self::ICONS[$s[0]] ?? 'fa-circle-o'];
        }

        $groups = [];
        foreach (self::GROUPS as [$title, $codes]) {
            $tiles = [];
            foreach ($codes as $code) {
                if (isset($byCode[$code])) {
                    $tiles[] = $byCode[$code];
                    unset($byCode[$code]);
                }
            }
            $groups[] = ['title' => $title, 'tiles' => $tiles];
        }

        // Нов раздел, който още не е в подредбата, не бива да изчезне от таблото.
        if ($byCode !== []) {
            $groups[array_key_last($groups)]['tiles'] = [...$groups[array_key_last($groups)]['tiles'], ...array_values($byCode)];
        }

        return $groups;
    }

    /** @return array<string, int>|null null, ако таблицата със задачи още не е създадена */
    private function jobCounts(): ?array
    {
        try {
            return $this->ai()->jobs()->counts();
        } catch (\Throwable) {
            return null;
        }
    }
}
