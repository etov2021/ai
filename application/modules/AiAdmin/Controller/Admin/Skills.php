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
        $rows = null;
        try {
            $rows = $this->ai()->skills()->all();
        } catch (\Throwable) {
        }

        return [
            'form' => new Form($this->formPath('knowledge')),
            'ready' => $rows !== null,
            'rows' => array_map(fn ($s) => ['item' => $s, 'edit' => $this->url('skills', 'edit', $s->code)], $rows ?? []),
            'addUrl' => $this->url('skills', 'edit'),
            'importUrl' => $this->url('skills', 'import'),
            'deleteUrl' => $this->url('skills', 'delete'),
            'homeUrl' => $this->url('index'),
        ];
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
