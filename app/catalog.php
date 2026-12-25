<?php

declare(strict_types=1);

/**
 * Oracle 저장 프로시저 `sp_list_food_items`를 호출해 음식 카탈로그를 읽어온다.
 *
 * 반환 형식: [카테고리 목록($groups), 메뉴 ID별 음식 정보($items)]
 * - grams 모드: 기본 식품(100g당 열량으로 g 입력 비례 계산)
 * - serving 모드: 프랜차이즈 배달 음식(마리/조각/개/잔 단위 자동 계산)
 */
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
            // 쉼표로 저장된 수량 빠른 선택 버튼 목록(예: "0.5,1,2")을 배열로 분리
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

// 운동 종류별 MET 강도 기준표 (2024 Adult Compendium of Physical Activities)
$activities = [
    'walk' => ['걷기 (보통 속도)', 3.8],        // 17190
    'brisk-walk' => ['빠르게 걷기', 4.8],        // 17200
    'run' => ['달리기 (약 8km/h)', 8.5],        // 12030
    'cycle' => ['자전거 (가벼운 속도)', 4.0],   // 01010
    'weights' => ['근력 운동 (일반)', 3.5],     // 02054
    'swim' => ['수영 (느린 자유형)', 5.8],      // 18240
    'yoga' => ['하타 요가', 2.3],                 // 02150
];
