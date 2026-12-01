<?php

namespace AiAdmin\Controller\Admin;

use Ai\Exception\AiException;
use Ai\Skill\SkillParser;
use AiAdmin\Service\BaseController;
use Micro\Exception\Exception as CoreException;
use Micro\Form\Form;

/** Умения (skills): преизползваеми инструкции, които агентът зарежда само когато са му нужни. */
class Skills extends BaseController
{
    public function indexAction()
    {
        $session = session('AiSkills');
        $report = $session->report ?? null;
        unset($session->report);

        $rows = null;
        try {
            $rows = $this->ai()->skills()->all();
        } catch (\Throwable) {
        }

        return [
            'form' => new Form($this->formPath('knowledge')),
            'ready' => $rows !== null,
            'report' => is_array($report) ? $report : null,
            'rows' => array_map(fn ($s) => ['item' => $s, 'edit' => $this->url('skills', 'edit', $s->code)], $rows ?? []),
            'addUrl' => $this->url('skills', 'edit'),
            'importUrl' => $this->url('skills', 'import'),
            'discoverUrl' => $this->url('skills', 'discover'),
            'deleteUrl' => $this->url('skills', 'delete'),
            'homeUrl' => $this->url('index'),
        ];
    }

    /** Търси умения в публично хранилище на GitHub (адрес на хранилище, папка или SKILL.md) и ги показва за избор. */
    public function discoverAction()
    {
        $post = $this->post();
        if (!$this->request->isPost() || !(new Form($this->formPath('knowledge')))->isValid($post)) {
            return $this->redirect($this->url('skills'));
        }

        @set_time_limit(60);

        try {
            $found = $this->ai()->skillImporter()->discover((string) ($post['url'] ?? ''));
        } catch (AiException $e) {
            return $this->redirect($this->url('skills'), $e->getMessage(), 'danger');
        }

        return [
            'form' => new Form($this->formPath('knowledge')),
            'found' => $found,
            'url' => (string) ($post['url'] ?? ''),
            'importGithubUrl' => $this->url('skills', 'importGithub'),
            'backUrl' => $this->url('skills'),
        ];
    }

    /** Внася избраните умения като неактивни: външен текст се преглежда от човек, преди да стане инструкции към модела. */
    public function importGithubAction()
    {
        $post = $this->post();
        if (!$this->request->isPost() || !(new Form($this->formPath('knowledge')))->isValid($post)) {
            return $this->redirect($this->url('skills'));
        }

        @set_time_limit(180);

        $paths = array_values(array_filter((array) ($post['paths'] ?? []), 'is_string'));
        try {
            $results = $this->ai()->skillImporter()->import((string) ($post['owner'] ?? ''), (string) ($post['repo'] ?? ''), (string) ($post['ref'] ?? ''), $paths);
        } catch (AiException $e) {
            return $this->redirect($this->url('skills'), $e->getMessage(), 'danger');
        }

        $counts = array_count_values(array_column($results, 'status'));
        $this->audit('skill.import', 'skill', null, [
            'source' => $post['owner'] . '/' . $post['repo'], 'ref' => $post['ref'],
            'imported' => $counts['imported'] ?? 0, 'updated' => $counts['updated'] ?? 0, 'skipped' => $counts['skipped'] ?? 0,
        ]);

        session('AiSkills')->report = $results;

        return $this->redirect($this->url('skills'), sprintf(
            'Внесени: %d, обновени: %d, пропуснати: %d. Внесените са неактивни: прегледайте ги и ги включете.',
            $counts['imported'] ?? 0,
            $counts['updated'] ?? 0,
            $counts['skipped'] ?? 0,
        ));
    }

    public function editAction()
    {
        $code = (string) $this->request->getParam('id', '');
        $existing = $code !== '' ? $this->ai()->skills()->findByCode($code) : null;
        if ($code !== '' && $existing === null) {
            throw new CoreException('Записът не е намерен', 404);
        }

        $form = new Form($this->formPath('skills-edit'));
        $session = session('AiSkills');
        $draft = $session->draft ?? null;
        unset($session->draft);

        if ($existing) {
            $form->removeElement('code');
            $form->populate([
                'name' => $existing->name, 'description' => $existing->description,
                'instructions' => $existing->instructions, 'active' => $existing->active ? 1 : 0,
            ]);
        } elseif (is_array($draft)) {
            // От импорт на SKILL.md: потребителят преглежда и допълва, преди да запише.
            $form->populate($draft + ['active' => 1]);
        } else {
            $form->populate(['active' => 1]);
        }

        if ($this->request->isPost()) {
            $post = $this->post();

            if (isset($post['btnBack'])) {
                return $this->redirect($this->url('skills'));
            }

            if ($form->isValid($post)) {
                try {
                    $saved = $this->ai()->skills()->save(
                        $existing ? $existing->code : (string) $post['code'],
                        (string) $post['name'],
                        (string) $post['description'],
                        (string) $post['instructions'],
                        !empty($post['active']),
                    );

                    return $this->redirect(
                        isset($post['btnApply']) ? $this->url('skills', 'edit', $saved->code) : $this->url('skills'),
                        'Информацията е записана',
                    );
                } catch (AiException $e) {
                    flash()->setMessage($e->getMessage(), 'danger');
                }
            }
        }

        return ['form' => $form, 'item' => $existing];
    }

    /** Поставен текст на SKILL.md се разпознава и отваря в редакция за преглед; нищо не се записва без потвърждение. */
    public function importAction()
    {
        $post = $this->post();
        if (!$this->request->isPost() || !(new Form($this->formPath('knowledge')))->isValid($post)) {
            return $this->redirect($this->url('skills'));
        }

        try {
            $parsed = SkillParser::parse((string) ($post['markdown'] ?? ''));
        } catch (AiException $e) {
            return $this->redirect($this->url('skills'), $e->getMessage(), 'danger');
        }

        session('AiSkills')->draft = $parsed;

        return $this->redirect($this->url('skills', 'edit'), 'Прегледайте и допълнете полетата, после запишете.', 'info');
    }

    public function deleteAction()
    {
        $post = $this->post();

        if ($this->request->isPost() && (new Form($this->formPath('knowledge')))->isValid($post) && is_string($post['code'] ?? null) && $post['code'] !== '') {
            $this->ai()->skills()->delete($post['code']);

            return $this->redirect($this->url('skills'), 'Умението е изтрито.');
        }

        return $this->redirect($this->url('skills'));
    }
}
