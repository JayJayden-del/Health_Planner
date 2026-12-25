<?php
// 엄격한 타입 검사 활성화
declare(strict_types=1);

// Oracle 저장 프로시저(sp_list_food_items)를 호출해 음식 목록을 불러오는 함수입니다.
// 반환값은 [카테고리 배열, 메뉴 ID별 음식 상세 정보 배열] 형태의 2칸 배열입니다.
function loadFoodCatalog(OracleDatabase $db): array
{
    // Oracle 저장 프로시저 sp_list_food_items를 실행해 OUT SYS_REFCURSOR 결과를 배열로 받습니다.
    $rows = $db->callCursor('BEGIN sp_list_food_items(:cursor); END;');

    $groups = []; // HTML <optgroup>에 쓸 카테고리 목록 (예: 'chicken' => '배달 치킨 (마리 단위)')
    $items = [];  // 메뉴 고유 ID별 상세 정보 (예: 'f015' => ['name' => '맥도날드 빅맥', ...])

    // DB에서 가져온 행($row)을 하나씩 순회하며 화면과 저장 로직에서 쓰기 좋은 형태로 정리합니다.
    foreach ($rows as $row) {
        $groupKey = (string) $row['group_key']; // 카테고리 키 (예: basic, chicken, pizza)
        // ??= 는 Null 병합 대입 연산자: $groups[$groupKey]가 아직 비어 있을 때만 라벨을 저장합니다.
        $groups[$groupKey] ??= (string) $row['group_label'];
        // 계산 방식이 'serving'이면 수량 기반(배달 음식), 그 외에는 'grams'(기본 식품)로 판단합니다.
        $mode = ($row['calc_mode'] ?? 'grams') === 'serving' ? 'serving' : 'grams';

        if ($mode === 'serving') {
            // DB에 '0.5,1,2'처럼 쉼표로 저장된 프리셋 문자열을 분해(explode)하고 공백 제거(trim) 후 빈 항목을 걸러냅니다.
            // static fn (string $value): bool => ... 는 짧은 화살표 함수(Arrow Function) 문법입니다.
            $presets = array_values(array_filter(
                array_map('trim', explode(',', (string) ($row['presets'] ?? ''))),
                static fn (string $value): bool => $value !== ''
            ));
            // 수량 기반 배달 음식 정보를 메뉴 ID('f009' 등) 키 아래에 저장합니다.
            $items[(string) $row['id']] = [
                'food_key' => (string) $row['food_key'],                      // 브랜드 통일 키 (예: mcdonalds)
                'group' => $groupKey,                                         // 소속 카테고리 키
                'mode' => 'serving',                                          // 수량 기반 계산 모드
                'name' => (string) $row['name'],                              // 화면에 표시할 메뉴 이름
                'unit' => (string) ($row['unit'] ?: '개'),                    // 단위 (비어 있으면 기본 '개')
                'default_servings' => (float) ($row['default_servings'] ?: '1'), // 기본 수량 (실수형 변환)
                'presets' => $presets,                                        // 빠른 선택 버튼 배열
                'grams' => (float) ($row['serving_grams'] ?: '0'),            // 1단위 기준 공식 중량(g)
                'kcal' => (float) ($row['serving_kcal'] ?: '0'),              // 1단위 기준 공식 칼로리(kcal)
                'kcal_per_100g' => (float) $row['kcal_per_100g'],             // 100g당 환산 칼로리
                'note' => (string) ($row['note'] ?? ''),                      // 공식 출처 안내 문구
            ];
        } else {
            // g 입력 기반 기본 식품 정보를 메뉴 ID('f001' 등) 키 아래에 저장합니다.
            $items[(string) $row['id']] = [
                'food_key' => (string) $row['food_key'],          // 'basic'
                'group' => $groupKey,                             // 'basic'
                'mode' => 'grams',                                // 그램 입력 모드
                'name' => (string) $row['name'],                  // 식품 이름 (예: 흰쌀밥)
                'kcal_per_100g' => (float) $row['kcal_per_100g'], // 100g당 칼로리
            ];
        }
    }

    // [$groups, $items] 배열로 묶어 반환하면 호출 쪽에서 [$foodGroups, $foods] = loadFoodCatalog($db)로 바로 풀어 받을 수 있습니다.
    return [$groups, $items];
}

// 운동 종류와 MET(운동 강도 지수) 기준표입니다. (2024 Adult Compendium of Physical Activities 기준)
// 형식: '운동키' => ['화면에 표시할 이름', MET 수치]
$activities = [
    'walk' => ['걷기 (보통 속도)', 3.8],        // Compendium 코드 17190
    'brisk-walk' => ['빠르게 걷기', 4.8],        // Compendium 코드 17200
    'run' => ['달리기 (약 8km/h)', 8.5],        // Compendium 코드 12030
    'cycle' => ['자전거 (가벼운 속도)', 4.0],   // Compendium 코드 01010
    'weights' => ['근력 운동 (일반)', 3.5],     // Compendium 코드 02054
    'swim' => ['수영 (느린 자유형)', 5.8],      // Compendium 코드 18240
    'yoga' => ['하타 요가', 2.3],                 // Compendium 코드 02150
];
