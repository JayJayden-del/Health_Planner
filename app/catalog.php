<?php

declare(strict_types=1);

// Food catalog is stored in Oracle `food_items` and read through `sp_list_food_items`.
function loadFoodCatalog(OracleDatabase $db): array
{
    $rows = $db->callCursor('BEGIN sp_list_food_items(:cursor); END;');

    $groups = [];
    $items = [];
    foreach ($rows as $row) {
        $groupKey = (string) $row['group_key'];
        $groups[$groupKey] ??= (string) $row['group_label'];
        $mode = ($row['calc_mode'] ?? 'grams') === 'serving' ? 'serving' : 'grams';

        if ($mode === 'serving') {
            $presets = array_values(array_filter(
                array_map('trim', explode(',', (string) ($row['presets'] ?? ''))),
                static fn (string $value): bool => $value !== ''
            ));
            $items[(string) $row['id']] = [
                'food_key' => (string) $row['food_key'],
                'group' => $groupKey,
                'mode' => 'serving',
                'name' => (string) $row['name'],
                'unit' => (string) ($row['unit'] ?: '개'),
                'default_servings' => (float) ($row['default_servings'] ?: '1'),
                'presets' => $presets,
                'grams' => (float) ($row['serving_grams'] ?: '0'),
                'kcal' => (float) ($row['serving_kcal'] ?: '0'),
                'kcal_per_100g' => (float) $row['kcal_per_100g'],
                'note' => (string) ($row['note'] ?? ''),
            ];
        } else {
            $items[(string) $row['id']] = [
                'food_key' => (string) $row['food_key'],
                'group' => $groupKey,
                'mode' => 'grams',
                'name' => (string) $row['name'],
                'kcal_per_100g' => (float) $row['kcal_per_100g'],
            ];
        }
    }

    return [$groups, $items];
}

// 2024 Adult Compendium of Physical Activities.
$activities = [
    'walk' => ['걷기 (보통 속도)', 3.8],        // 17190
    'brisk-walk' => ['빠르게 걷기', 4.8],        // 17200
    'run' => ['달리기 (약 8km/h)', 8.5],        // 12030
    'cycle' => ['자전거 (가벼운 속도)', 4.0],   // 01010
    'weights' => ['근력 운동 (일반)', 3.5],     // 02054
    'swim' => ['수영 (느린 자유형)', 5.8],      // 18240
    'yoga' => ['하타 요가', 2.3],                 // 02150
];
