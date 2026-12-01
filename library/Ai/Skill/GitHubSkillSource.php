<?php

declare(strict_types=1);

namespace Ai\Skill;

use Ai\Contract\HttpClientInterface;
use Ai\Exception\AiException;

/**
 * Чете умения (папки със SKILL.md) от публично хранилище в GitHub.
 * Адресите се строят само към api.github.com и raw.githubusercontent.com от проверени части (собственик, хранилище, клон, път):
 * подаден от потребителя адрес никога не се извиква директно, така че няма SSRF към други хостове.
 */
final class GitHubSkillSource
{
    private const MAX_SKILL_BYTES = 200_000;
    private const MAX_RESULTS = 300;
    private const TIMEOUT = 20;

    public function __construct(private HttpClientInterface $http, private ?string $token = null)
    {
    }

    /**
     * Разпознава "собственик/хранилище", адрес на хранилище, папка (tree), файл (blob) или raw адрес.
     * Клонът е първият сегмент след tree/blob (клон с "/" в името не се поддържа).
     *
     * @return array{owner: string, repo: string, ref: ?string, path: string} path е папката без крайно "/" (празно = цялото хранилище)
     * @throws AiException
     */
    public static function parse(string $input): array
    {
        $input = trim($input);
        if (preg_match('~^([A-Za-z0-9-]{1,39})/([A-Za-z0-9._-]{1,100})$~', $input, $m) === 1) {
            return self::location($m[1], $m[2], null, []);
        }

        $parts = parse_url($input);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (($parts['scheme'] ?? '') !== 'https' || !in_array($host, ['github.com', 'www.github.com', 'raw.githubusercontent.com'], true)) {
            throw new AiException('Подайте адрес от github.com (хранилище или папка) или "собственик/хранилище".');
        }

        $segments = array_values(array_filter(explode('/', (string) ($parts['path'] ?? '')), static fn (string $s): bool => $s !== ''));
        $segments = array_map('rawurldecode', $segments);
        if (count($segments) < 2) {
            throw new AiException('Адресът трябва да сочи към хранилище: github.com/собственик/хранилище.');
        }

        [$owner, $repo] = $segments;
        $ref = null;
        $path = [];
        if ($host === 'raw.githubusercontent.com') {
            $ref = $segments[2] ?? null;
            $path = array_slice($segments, 3);
        } elseif (isset($segments[2]) && in_array($segments[2], ['tree', 'blob'], true)) {
            $ref = $segments[3] ?? null;
            $path = array_slice($segments, 4);
        }

        // Сочен е файлът SKILL.md: умението е папката му.
        if ($path !== [] && strcasecmp((string) end($path), 'SKILL.md') === 0) {
            array_pop($path);
        }

        return self::location($owner, preg_replace('/\.git$/', '', $repo) ?? $repo, $ref, $path);
    }

    /**
     * Намира всички SKILL.md под зададената папка с едно извикване на API.
     *
     * @param array{owner: string, repo: string, ref: ?string, path: string} $location
     * @return array{ref: string, items: list<array{path: string, name: string}>, more: bool}
     * @throws AiException
     */
    public function discover(array $location): array
    {
        $ref = $location['ref'] ?? $this->defaultBranch($location['owner'], $location['repo']);
        self::assertRef($ref);

        $data = $this->api(sprintf('/repos/%s/%s/git/trees/%s?recursive=1', $location['owner'], $location['repo'], rawurlencode($ref)));
        $prefix = $location['path'] === '' ? '' : $location['path'] . '/';

        $items = [];
        foreach ((array) ($data['tree'] ?? []) as $entry) {
            $path = (string) ($entry['path'] ?? '');
            if (($entry['type'] ?? '') !== 'blob' || ($path !== 'SKILL.md' && !str_ends_with($path, '/SKILL.md')) || ($prefix !== '' && !str_starts_with($path, $prefix))) {
                continue;
            }
            $dir = dirname($path);
            $items[] = ['path' => $path, 'name' => $dir === '.' ? $location['repo'] : basename($dir)];
        }
        usort($items, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));

        return [
            'ref' => $ref,
            'items' => array_slice($items, 0, self::MAX_RESULTS),
            // GitHub съкращава много големи дървета: тогава списъкът може да е непълен.
            'more' => count($items) > self::MAX_RESULTS || ($data['truncated'] ?? false) === true,
        ];
    }

    /**
     * Съдържанието на един SKILL.md.
     *
     * @throws AiException
     */
    public function fetch(string $owner, string $repo, string $ref, string $filePath): string
    {
        self::assertLocation($owner, $repo, $ref);
        $segments = explode('/', $filePath);
        foreach ($segments as $segment) {
            self::assertSegment($segment);
        }
        if (end($segments) !== 'SKILL.md') {
            throw new AiException('Очаква се файл SKILL.md.');
        }

        $url = sprintf('https://raw.githubusercontent.com/%s/%s/%s/%s', $owner, $repo, rawurlencode($ref), implode('/', array_map('rawurlencode', $segments)));
        $response = $this->http->get($url, ['User-Agent' => 'aiimpl-skill-import'], self::TIMEOUT);

        if ($response->status === 404) {
            throw new AiException('Файлът не е намерен: ' . $filePath);
        }
        if ($response->status !== 200) {
            throw new AiException(sprintf('GitHub върна грешка %d за %s.', $response->status, $filePath));
        }
        if (strlen($response->body) > self::MAX_SKILL_BYTES) {
            throw new AiException('Файлът е прекалено голям: ' . $filePath);
        }

        return $response->body;
    }

    /** Адрес за показване и за запомняне на източника (папката на умението). */
    public static function sourceUrl(string $owner, string $repo, string $ref, string $filePath): string
    {
        $dir = dirname($filePath);

        return sprintf('https://github.com/%s/%s', $owner, $repo) . ($dir === '.' ? '' : sprintf('/tree/%s/%s', $ref, $dir));
    }

    private function defaultBranch(string $owner, string $repo): string
    {
        $branch = (string) ($this->api(sprintf('/repos/%s/%s', $owner, $repo))['default_branch'] ?? '');
        self::assertRef($branch);

        return $branch;
    }

    /**
     * @return array<string, mixed>
     * @throws AiException
     */
    private function api(string $path): array
    {
        $headers = ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'aiimpl-skill-import', 'X-GitHub-Api-Version' => '2022-11-28'];
        // Токенът се праща само на api.github.com; без него лимитът е 60 заявки на час на IP.
        if ($this->token !== null && $this->token !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->token;
        }

        $response = $this->http->get('https://api.github.com' . $path, $headers, self::TIMEOUT);
        if ($response->status === 403 || $response->status === 429) {
            throw new AiException('Лимитът на GitHub е изчерпан (60 заявки на час без токен). Изчакайте или задайте GITHUB_TOKEN в .env.');
        }
        if ($response->status === 404) {
            throw new AiException('Хранилището или клонът не е намерен. Частни хранилища се поддържат само с GITHUB_TOKEN.');
        }
        if ($response->status !== 200) {
            throw new AiException(sprintf('GitHub върна грешка %d.', $response->status));
        }

        $data = json_decode($response->body, true);

        return is_array($data) ? $data : throw new AiException('GitHub върна неразбираем отговор.');
    }

    /**
     * @param list<string> $path
     * @return array{owner: string, repo: string, ref: ?string, path: string}
     */
    private static function location(string $owner, string $repo, ?string $ref, array $path): array
    {
        self::assertLocation($owner, $repo, $ref ?? 'main');
        if (count($path) > 8) {
            throw new AiException('Пътят е прекалено дълбок.');
        }
        foreach ($path as $segment) {
            self::assertSegment($segment);
        }

        return ['owner' => $owner, 'repo' => $repo, 'ref' => $ref, 'path' => implode('/', $path)];
    }

    /** @throws AiException */
    private static function assertLocation(string $owner, string $repo, string $ref): void
    {
        if (preg_match('/^[A-Za-z0-9-]{1,39}$/', $owner) !== 1 || preg_match('/^[A-Za-z0-9._-]{1,100}$/', $repo) !== 1 || $repo === '.' || $repo === '..') {
            throw new AiException('Невалиден собственик или хранилище.');
        }
        self::assertRef($ref);
    }

    /** @throws AiException */
    private static function assertRef(string $ref): void
    {
        if (preg_match('/^[A-Za-z0-9._-]{1,100}$/', $ref) !== 1 || str_contains($ref, '..')) {
            throw new AiException('Невалиден клон или етикет (имена с "/" не се поддържат).');
        }
    }

    /** @throws AiException */
    private static function assertSegment(string $segment): void
    {
        if (preg_match('/^[A-Za-z0-9._@+ -]{1,100}$/', $segment) !== 1 || $segment === '.' || $segment === '..') {
            throw new AiException('Невалиден път.');
        }
    }
}
