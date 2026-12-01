<?php

declare(strict_types=1);

namespace Ai\Skill;

use Ai\Exception\AiException;

/**
 * Внася избрани умения от GitHub като НЕАКТИВНИ: външен текст става инструкции към модела, затова първо се преглежда от човек.
 * Обновява само умения от същия източник; ръчно написано или от друг източник умение с такъв код не се пипа.
 */
final class SkillImporter
{
    public const MAX_PER_IMPORT = 30;
    private const MAX_DESCRIPTION = 300;

    public function __construct(private SkillRepository $skills, private GitHubSkillSource $source)
    {
    }

    /**
     * Търси умения по адрес и отбелязва кои вече са внесени от същото място (за обновяване).
     *
     * @return array{owner: string, repo: string, ref: string, more: bool, items: list<array{path: string, name: string, imported: bool}>}
     * @throws AiException
     */
    public function discover(string $url): array
    {
        $location = GitHubSkillSource::parse($url);
        $found = $this->source->discover($location);

        $known = [];
        foreach ($this->skills->all() as $skill) {
            if ($skill->source !== null) {
                $known[$skill->source] = true;
            }
        }

        $items = array_map(fn (array $item): array => $item + [
            'imported' => isset($known[GitHubSkillSource::sourceUrl($location['owner'], $location['repo'], $found['ref'], $item['path'])]),
        ], $found['items']);

        return ['owner' => $location['owner'], 'repo' => $location['repo'], 'ref' => $found['ref'], 'more' => $found['more'], 'items' => $items];
    }

    /**
     * @param list<string> $paths пътища до SKILL.md във хранилището
     * @return list<array{path: string, status: string, code: string, message: string}> status: imported, updated, skipped
     * @throws AiException
     */
    public function import(string $owner, string $repo, string $ref, array $paths): array
    {
        $paths = array_values(array_unique($paths));
        if ($paths === []) {
            throw new AiException('Изберете поне едно умение.');
        }
        if (count($paths) > self::MAX_PER_IMPORT) {
            throw new AiException(sprintf('Най-много %d умения наведнъж.', self::MAX_PER_IMPORT));
        }

        $results = [];
        foreach ($paths as $path) {
            try {
                $results[] = $this->importOne($owner, $repo, $ref, (string) $path);
            } catch (AiException $e) {
                $results[] = ['path' => (string) $path, 'status' => 'skipped', 'code' => '', 'message' => $e->getMessage()];
            }
        }

        return $results;
    }

    /**
     * @return array{path: string, status: string, code: string, message: string}
     * @throws AiException
     */
    private function importOne(string $owner, string $repo, string $ref, string $path): array
    {
        $parsed = SkillParser::parse($this->source->fetch($owner, $repo, $ref, $path));
        $folder = basename(dirname($path)) === '.' ? $repo : basename(dirname($path));

        $code = $parsed['code'] !== '' ? $parsed['code'] : SkillParser::slug($folder);
        if ($code === '') {
            throw new AiException('Не може да се получи код от името (латински букви, цифри и тирета, започва с буква).');
        }
        $name = $parsed['name'] !== '' ? $parsed['name'] : $folder;
        if ($parsed['description'] === '') {
            throw new AiException('Липсва description: по него агентът решава кога да ползва умението.');
        }
        if (mb_strlen($parsed['instructions']) > 20000) {
            throw new AiException(sprintf('Инструкциите са %d знака (максимумът е 20000).', mb_strlen($parsed['instructions'])));
        }

        $sourceUrl = GitHubSkillSource::sourceUrl($owner, $repo, $ref, $path);
        $existing = $this->skills->findByCode($code);
        if ($existing !== null && $existing->source !== $sourceUrl) {
            throw new AiException(sprintf('Кодът „%s“ вече е зает от %s.', $code, $existing->source === null ? 'ръчно създадено умение' : 'умение от друг източник'));
        }

        $notes = [];
        $description = $parsed['description'];
        if (mb_strlen($description) > self::MAX_DESCRIPTION) {
            $description = rtrim(mb_substr($description, 0, self::MAX_DESCRIPTION - 1)) . '…';
            $notes[] = 'описанието е съкратено до ' . self::MAX_DESCRIPTION . ' знака';
        }
        // Папките scripts/, references/ и assets/ не се внасят, а агентите тук не изпълняват код.
        if (preg_match('~\b(scripts|references|assets)/~i', $parsed['instructions']) === 1) {
            $notes[] = 'препраща към файлове или скриптове от пакета, които не се внасят';
        }

        try {
            $this->skills->save($code, $name, $description, $parsed['instructions'], false, $sourceUrl);
        } catch (AiException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Колоната "source" идва с миграция 022.
            throw new AiException(preg_match('/source|column/i', $e->getMessage()) === 1 ? 'Изпълнете миграция 022_skill_source.sql.' : 'Записът не успя.');
        }

        return [
            'path' => $path,
            'status' => $existing === null ? 'imported' : 'updated',
            'code' => $code,
            'message' => ($existing === null ? 'внесено' : 'обновено') . ' (неактивно)' . ($notes === [] ? '' : '; ' . implode('; ', $notes)),
        ];
    }
}
