<?php

namespace AiAdmin\Controller\Admin;

use Ai\Exception\AiException;
use AiAdmin\Service\BaseController;
use Micro\Exception\Exception as CoreException;
use Micro\Form\Form;

class Agents extends BaseController
{
    public function indexAction()
    {
        $agents = $this->safely(fn () => $this->ai()->agents()->all());

        return [
            'form' => new Form($this->formPath('knowledge')),
            'rows' => array_map(fn ($a) => ['item' => $a, 'edit' => $this->url('agents', 'edit', $a->code)], $agents),
            'addUrl' => $this->url('agents', 'edit'),
            'homeUrl' => $this->url('index'),
        ];
    }

    public function editAction()
    {
        $code = (string) $this->request->getParam('id', '');
        $existing = $code !== '' ? $this->ai()->agents()->findByCode($code) : null;
        if ($code !== '' && $existing === null) {
            throw new CoreException('Записът не е намерен', 404);
        }

        $modelOptions = $this->safely(fn () => $this->ai()->models()->options());
        $tools = $this->safely(fn () => $this->ai()->tools()->all());

        $form = new Form($this->formPath('agents-edit'));
        $form->getElement('modelId')->setMultiOptions($modelOptions);
        $form->getElement('escalationModelId')->setMultiOptions($modelOptions);

        if ($existing) {
            $form->removeElement('code');
            $form->populate([
                'name' => $existing->name, 'systemPrompt' => $existing->systemPrompt, 'modelId' => $existing->modelId,
                'escalationModelId' => $existing->escalation?->modelId,
                'temperature' => $existing->temperature, 'maxTokens' => $existing->maxTokens,
                'maxSteps' => $existing->maxSteps, 'timeoutSeconds' => $existing->timeoutSeconds,
                'active' => $existing->active ? 1 : 0,
            ]);
        } else {
            $form->populate(['maxSteps' => 5, 'timeoutSeconds' => 120, 'active' => 1]);
        }

        $selectedTools = $existing ? $existing->toolCodes : [];

        // Таблиците за документи може да липсват (миграциите не са изпълнени): редакцията на агента не бива да се чупи.
        $documents = [];
        $selectedDocs = [];
        try {
            $documents = $this->ai()->documents()->all();
            $selectedDocs = $existing ? ($this->ai()->documents()->idsForAgent($existing->id) ?? []) : [];
        } catch (\Throwable) {
        }

        // Умения (миграция 020): липсата на таблиците не бива да чупи редакцията.
        $skills = [];
        $selectedSkills = [];
        try {
            $skills = $this->ai()->skills()->all();
            $selectedSkills = $existing ? $this->ai()->skills()->codesForAgent($existing->id) : [];
        } catch (\Throwable) {
        }

        if ($this->request->isPost()) {
            $post = $this->post();
            $selectedTools = array_values(array_filter((array) ($post['tools'] ?? []), 'is_string'));
            $selectedSkills = array_values(array_filter((array) ($post['skills'] ?? []), 'is_string'));
            $selectedDocs = array_values(array_map('intval', array_filter((array) ($post['documents'] ?? []), static fn ($v) => is_string($v) && ctype_digit($v))));

            if (isset($post['btnBack'])) {
                return $this->redirect($this->url('agents'));
            }

            if ($form->isValid($post)) {
                try {
                    $saved = $this->ai()->agents()->save(
                        $existing ? $existing->code : (string) $post['code'],
                        (string) $post['name'],
                        (string) $post['systemPrompt'],
                        (int) $post['modelId'],
                        $selectedTools,
                        self::decimalOrNull($post['temperature'] ?? ''),
                        self::intOrNull($post['maxTokens'] ?? ''),
                        (int) $post['maxSteps'],
                        (int) $post['timeoutSeconds'],
                        !empty($post['active']),
                        null,
                        self::intOrNull($post['escalationModelId'] ?? ''),
                    );

                    try {
                        $this->ai()->documents()->setAgentDocuments($saved->id, $selectedDocs);
                    } catch (\Throwable) {
                        if ($selectedDocs !== []) {
                            flash()->setMessage('Документите на агента не са записани: изпълнете миграции 009 и 010.', 'warning');
                        }
                    }

                    try {
                        $this->ai()->skills()->setForAgent($saved->id, $selectedSkills);
                    } catch (AiException $e) {
                        flash()->setMessage($e->getMessage(), 'danger');
                    } catch (\Throwable) {
                        if ($selectedSkills !== []) {
                            flash()->setMessage('Уменията на агента не са записани: изпълнете миграция 020.', 'warning');
                        }
                    }

                    return $this->redirect(
                        isset($post['btnApply']) ? $this->url('agents', 'edit', $saved->code) : $this->url('agents'),
                        'Информацията е записана',
                    );
                } catch (AiException $e) {
                    flash()->setMessage($e->getMessage(), 'danger');
                }
            }
        }

        return [
            'form' => $form, 'item' => $existing, 'tools' => $tools, 'selectedTools' => $selectedTools,
            'documents' => $documents, 'selectedDocs' => $selectedDocs, 'skills' => $skills, 'selectedSkills' => $selectedSkills,
        ];
    }
}
