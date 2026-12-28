<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/** Lesbare Fassung der OpenAPI-Beschreibung für `/api/docs` (#397, W2). Ohne Personendaten, ohne Aufrufe. */
final class ApiReference
{
    private const METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    /** @return array{version: string, draft: bool, groups: list<array{name: string, description: string, operations: list<array{method: string, path: string, summary: string, ability: string|null}>}>} */
    public static function summary(): array
    {
        /** @var array{info: array<string, mixed>, tags?: list<array{name: string, description?: string}>, paths: array<string, array<string, mixed>>} $spec */
        $spec = json_decode((string) File::get(base_path('openapi/registry-v1.json')), true, 512, JSON_THROW_ON_ERROR);
        $groups = [];
        foreach ($spec['tags'] ?? [] as $tag) {
            $groups[$tag['name']] = ['name' => $tag['name'], 'description' => $tag['description'] ?? '', 'operations' => []];
        }
        foreach ($spec['paths'] as $path => $item) {
            foreach (self::METHODS as $method) {
                $operation = $item[$method] ?? null;
                if (! is_array($operation)) {
                    continue;
                }
                $name = is_string($operation['tags'][0] ?? null) ? $operation['tags'][0] : 'Weitere';
                $groups[$name] ??= ['name' => $name, 'description' => '', 'operations' => []];
                $groups[$name]['operations'][] = [
                    'method' => strtoupper($method),
                    'path' => '/api'.$path,
                    'summary' => is_string($operation['summary'] ?? null) ? $operation['summary'] : '',
                    'ability' => is_string($operation['x-eduksx-ability'] ?? null) ? $operation['x-eduksx-ability'] : null,
                ];
            }
        }

        return [
            'version' => is_string($spec['info']['version'] ?? null) ? $spec['info']['version'] : '',
            'draft' => ($spec['info']['x-registry-status'] ?? null) === 'draft',
            'groups' => array_values(array_filter($groups, fn (array $group): bool => $group['operations'] !== [])),
        ];
    }
}
