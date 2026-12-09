<?php

namespace Modules\Franchise\Support;

final class FranchiseVisitChecklistCatalog
{
    public const TEMPLATE_CODE = 'mybee_ops_v1';

    public const CUSTOM_GROUP_ID = 'custom';

    public static function customGroup(array $lists = []): array
    {
        return [
            'id' => self::CUSTOM_GROUP_ID,
            'title_ar' => 'قوائم المانح',
            'title_en' => 'Grantor lists',
            'hint_ar' => 'قوائم فحص يضيفها المانح فوق إطار التشغيل المعتمد.',
            'hint_en' => 'Grantor-defined checklists on top of the locked operating frame.',
            'lists' => array_values($lists),
        ];
    }

    public static function listIdFromLibrary(int $libraryId): string
    {
        return 'c'.$libraryId;
    }

    public static function itemKey(int $libraryId, int $itemId): string
    {
        return 'c'.$libraryId.'i'.$itemId;
    }

    public static function isCustomListId(string $listId): bool
    {
        return (bool) preg_match('/^c\d+$/', $listId);
    }

    public static function isCustomItemKey(string $key): bool
    {
        return (bool) preg_match('/^c\d+i\d+$/', $key);
    }

    public static function libraryIdFromListId(string $listId): ?int
    {
        if (! self::isCustomListId($listId)) {
            return null;
        }

        return (int) substr($listId, 1);
    }

    /**
     * @param  list<array{id: int, title_ar: string, title_en?: string, items: list<array<string, mixed>>}>  $libraryLists
     * @return list<array<string, mixed>>
     */
    public static function snapshotListsFromLibrary(array $libraryLists): array
    {
        $out = [];
        foreach ($libraryLists as $list) {
            $libraryId = (int) $list['id'];
            $items = [];
            foreach ($list['items'] ?? [] as $item) {
                $itemId = (int) ($item['id'] ?? 0);
                if ($libraryId <= 0 || $itemId <= 0) {
                    continue;
                }
                $labelAr = trim((string) ($item['label_ar'] ?? ''));
                if ($labelAr === '') {
                    continue;
                }
                $labelEn = trim((string) ($item['label_en'] ?? ''));
                $items[] = [
                    'key' => self::itemKey($libraryId, $itemId),
                    'label_ar' => $labelAr,
                    'label_en' => $labelEn !== '' ? $labelEn : $labelAr,
                    'critical' => (bool) ($item['is_critical'] ?? $item['critical'] ?? false),
                    'requires_note' => (bool) ($item['requires_note'] ?? false),
                ];
            }
            $titleAr = trim((string) ($list['title_ar'] ?? ''));
            if ($titleAr === '' || $items === []) {
                continue;
            }
            $titleEn = trim((string) ($list['title_en'] ?? ''));
            $out[] = [
                'id' => self::listIdFromLibrary($libraryId),
                'custom' => true,
                'library_id' => $libraryId,
                'title_ar' => $titleAr,
                'title_en' => $titleEn !== '' ? $titleEn : $titleAr,
                'items' => $items,
            ];
        }

        return $out;
    }

    /**
     * Replace or append the grantor custom group. Empty lists drop the group.
     *
     * @param  list<array<string, mixed>>  $customLists
     */
    public static function mergeCustomLists(array $payload, array $customLists): array
    {
        $groups = array_values($payload['groups'] ?? []);
        $idx = null;
        foreach ($groups as $i => $group) {
            if (($group['id'] ?? '') === self::CUSTOM_GROUP_ID) {
                $idx = $i;
                break;
            }
        }

        if ($customLists === []) {
            if ($idx !== null) {
                unset($groups[$idx]);
                $payload['groups'] = array_values($groups);
            }

            return $payload;
        }

        $group = $idx !== null ? $groups[$idx] : self::customGroup();
        $group['lists'] = array_values($customLists);
        if ($idx !== null) {
            $groups[$idx] = $group;
        } else {
            $groups[] = $group;
        }
        $payload['groups'] = array_values($groups);

        return $payload;
    }

    /**
     * @return array{group_id: string, group_index: int, list_index: int, list: array<string, mixed>}|null
     */
    public static function findList(?array $payload, string $listId): ?array
    {
        foreach ($payload['groups'] ?? [] as $gi => $group) {
            foreach ($group['lists'] ?? [] as $li => $list) {
                if ((string) ($list['id'] ?? '') === $listId) {
                    return [
                        'group_id' => (string) ($group['id'] ?? ''),
                        'group_index' => (int) $gi,
                        'list_index' => (int) $li,
                        'list' => $list,
                    ];
                }
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public static function appendItemsToList(array $payload, string $listId, array $items): array
    {
        $found = self::findList($payload, $listId);
        if ($found === null || $items === []) {
            return $payload;
        }

        $existingKeys = [];
        foreach ($found['list']['items'] ?? [] as $item) {
            $existingKeys[(string) ($item['key'] ?? '')] = true;
        }
        $merged = $found['list']['items'] ?? [];
        foreach ($items as $item) {
            $key = (string) ($item['key'] ?? '');
            if ($key === '' || isset($existingKeys[$key])) {
                continue;
            }
            $item['custom'] = true;
            $merged[] = $item;
            $existingKeys[$key] = true;
        }
        $payload['groups'][$found['group_index']]['lists'][$found['list_index']]['items'] = $merged;

        return $payload;
    }

    public static function removeItemFromSnapshot(array $payload, string $itemKey): array
    {
        foreach ($payload['groups'] ?? [] as $gi => $group) {
            foreach ($group['lists'] ?? [] as $li => $list) {
                $kept = [];
                $hit = false;
                foreach ($list['items'] ?? [] as $item) {
                    if ((string) ($item['key'] ?? '') === $itemKey) {
                        $hit = true;
                        continue;
                    }
                    $kept[] = $item;
                }
                if (! $hit) {
                    continue;
                }
                $payload['groups'][$gi]['lists'][$li]['items'] = $kept;
                if (($list['custom'] ?? false) && $kept === []) {
                    unset($payload['groups'][$gi]['lists'][$li]);
                    $payload['groups'][$gi]['lists'] = array_values($payload['groups'][$gi]['lists']);
                    if (($payload['groups'][$gi]['lists'] ?? []) === []
                        && ($group['id'] ?? '') === self::CUSTOM_GROUP_ID
                    ) {
                        unset($payload['groups'][$gi]);
                        $payload['groups'] = array_values($payload['groups']);
                    }
                }

                return $payload;
            }
        }

        return $payload;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function customListsFromSnapshot(?array $payload): array
    {
        foreach ($payload['groups'] ?? [] as $group) {
            if (($group['id'] ?? '') === self::CUSTOM_GROUP_ID) {
                return array_values($group['lists'] ?? []);
            }
        }

        return [];
    }

    /**
     * @return array{
     *     code: string,
     *     version: int,
     *     title_ar: string,
     *     title_en: string,
     *     groups: list<array<string, mixed>>
     * }
     */
    public static function payload(): array
    {
        /** @var array{code: string, version: int, title_ar: string, title_en: string, groups: list<array<string, mixed>>} $payload */
        $payload = include dirname(__DIR__).'/data/visit-checklist-v1.php';

        return $payload;
    }

    public static function version(): int
    {
        return (int) self::payload()['version'];
    }

    /**
     * @return list<array{key: string, list_id: string, group_id: string, label_ar: string, label_en: string, critical: bool, requires_note: bool, note_hint_ar?: string, note_hint_en?: string}>
     */
    public static function flattenItems(?array $payload = null): array
    {
        $payload ??= self::payload();
        $rows = [];
        foreach ($payload['groups'] ?? [] as $group) {
            foreach ($group['lists'] ?? [] as $list) {
                foreach ($list['items'] ?? [] as $item) {
                    $rows[] = [
                        'key' => (string) $item['key'],
                        'list_id' => (string) $list['id'],
                        'group_id' => (string) $group['id'],
                        'label_ar' => (string) $item['label_ar'],
                        'label_en' => (string) ($item['label_en'] ?? $item['label_ar']),
                        'critical' => (bool) ($item['critical'] ?? false),
                        'requires_note' => (bool) ($item['requires_note'] ?? false),
                        'note_hint_ar' => (string) ($item['note_hint_ar'] ?? ''),
                        'note_hint_en' => (string) ($item['note_hint_en'] ?? ''),
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function itemsByKey(?array $payload = null): array
    {
        $map = [];
        foreach (self::flattenItems($payload) as $item) {
            $map[$item['key']] = $item;
        }

        return $map;
    }

    /**
     * @param  array<string, array{result?: string, notes?: string}>  $answers
     * @return list<string>
     */
    public static function validationErrors(array $answers, ?array $payload = null): array
    {
        $errors = [];
        foreach (self::flattenItems($payload) as $item) {
            $key = $item['key'];
            $answer = $answers[$key] ?? null;
            $result = is_array($answer) ? (string) ($answer['result'] ?? '') : '';
            $notes = is_array($answer) ? trim((string) ($answer['notes'] ?? '')) : '';

            if ($result === '' || ! in_array($result, FranchiseVisitResults::all(), true)) {
                $errors[] = $key;

                continue;
            }

            if (FranchiseVisitResults::requiresNote($result, $item['requires_note']) && $notes === '') {
                $errors[] = $key;
            }
        }

        return $errors;
    }
}
