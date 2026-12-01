<?php

namespace AiAdmin\Controller\Admin;

use Ai\Exception\AiException;
use Ai\Storage\ActiveFlag;
use AiAdmin\Service\BaseController;
use Micro\Form\Form;
use Micro\Http\Response\JsonResponse;

/**
 * Плъзгащите бутони "Статус" в списъците: сменят активността на запис без отваряне на формата (AJAX, отговор JSON).
 * Изисква същото право, както редакцията на самия запис, така че бутонът не дава повече достъп от формата.
 */
class Toggle extends BaseController
{
    // вид => [контролер, действие], чието право трябва да има потребителят.
    private const RIGHTS = [
        'agents' => ['Agents', 'edit'],
        'providers' => ['Providers', 'edit'],
        'models' => ['Models', 'edit'],
        'tools' => ['Tools', 'edit'],
        'workflows' => ['Workflows', 'edit'],
        'skills' => ['Skills', 'edit'],
        'budgets' => ['Budgets', 'index'],
        'automations' => ['Automations', 'save'],
        'mcp-tokens' => ['McpAccess', 'toggle'],
    ];

    /** Автоматизациите и MCP токените имат свои хранилища с допълнителна логика (следващо пускане, токен), затова минават през тях. */
    public function indexAction()
    {
        $post = $this->post();
        if (!$this->request->isPost() || !(new Form($this->formPath('knowledge')))->isValid($post)) {
            return $this->reply(false, 'Сесията е изтекла. Презаредете страницата.', 403);
        }

        $kind = (string) ($post['kind'] ?? '');
        $key = (string) ($post['key'] ?? '');
        $active = ($post['active'] ?? '') === '1';

        if (!isset(self::RIGHTS[$kind]) || $key === '') {
            return $this->reply(false, 'Невалидна заявка.', 400);
        }

        [$controller, $action] = self::RIGHTS[$kind];
        if (!is_allowed('AiAdmin\\Controller\\Admin\\' . $controller . '@' . $action)) {
            return $this->reply(false, 'Нямате право да променяте този запис.', 403);
        }

        try {
            match (true) {
                $kind === 'automations' && ctype_digit($key) => $this->ai()->automations()->setActive((int) $key, $active),
                $kind === 'mcp-tokens' && ctype_digit($key) => $this->ai()->mcpTokens()->setActive((int) $key, $active),
                ActiveFlag::supports($kind) => $this->ai()->activeFlag()->set($kind, $key, $active),
                default => throw new AiException('Невалиден запис.'),
            };
        } catch (AiException $e) {
            return $this->reply(false, $e->getMessage(), 422);
        }

        $this->audit('admin.toggle', $kind, $key, ['active' => $active]);

        return $this->reply(true, $active ? 'Включено.' : 'Изключено.', 200, $active);
    }

    private function reply(bool $ok, string $message, int $status = 200, ?bool $active = null): JsonResponse
    {
        return new JsonResponse(['ok' => $ok, 'message' => $message, 'active' => $active], $status);
    }
}
