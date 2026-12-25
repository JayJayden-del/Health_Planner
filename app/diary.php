<?php
// 엄격한 타입 검사 활성화
declare(strict_types=1);

// HTML에 사용자 입력을 출력할 때 <script> 같은 태그가 실행(XSS 공격)되지 않도록 특수 문자를 안전하게 바꿉니다.
// 예: '<' → '&lt;', '"' → '&quot;'
function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// $_GET, $_POST, $_COOKIE 같은 배열에서 원하는 키($name)의 문자열을 안전하게 꺼내 앞뒤 공백을 제거합니다.
// 값이 없거나 배열 등 이상한 타입이면 빈 문자열('')을 돌려줍니다.
function input(array $fields, string $name): string
{
    return is_string($fields[$name] ?? null) ? trim($fields[$name]) : '';
}

// 비어 있지 않고 올바른 UTF-8이며 최대 글자 수($maxLength) 이하인 필수 텍스트인지 검사합니다.
// 조건을 어기면 사용자에게 보여줄 안내 문구($message)를 담아 InvalidArgumentException을 던집니다.
function requiredText(array $fields, string $name, int $maxLength, string $message): string
{
    $value = input($fields, $name); // 공백 제거된 문자열 읽기
    // mb_strlen은 한글 한 글자를 1자로 정확히 세어줍니다. (일반 strlen은 한글 1자를 3바이트로 셉니다.)
    if ($value === '' || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $maxLength) {
        throw new InvalidArgumentException($message);
    }

    return $value;
}

// 정수 최대 4자리 + 선택적 소수점 첫째 자리(예: 150, 0.5, 148.1) 형식과 최소/최대 범위를 검증합니다.
function decimalInput(array $fields, string $name, float $min, float $max, string $message): float
{
    $value = input($fields, $name);
    // 정규식 /\A[0-9]{1,4}(?:\.[0-9])?\z/: 문자열 처음(\A)부터 끝(\z)까지 숫자 형식인지 확인
    if (!preg_match('/\A[0-9]{1,4}(?:\.[0-9])?\z/', $value) || (float) $value < $min || (float) $value > $max) {
        throw new InvalidArgumentException($message);
    }

    return (float) $value; // 실수(float)로 변환해 반환
}

// 랜덤 6바이트를 16진수 문자열(12글자, 예: 'a3f91b04c2e1')로 만들어 레코드 고유 ID로 사용합니다.
function shortId(): string
{
    return bin2hex(random_bytes(6));
}

// 소수점 첫째 자리로 반올림한 숫자를 문자열로 바꿉니다. 정수면 '.0'을 뗍니다. (예: 228.0 → '228', 0.5 → '0.5')
function formatDecimal(float $value): string
{
    $rounded = round($value, 1); // 소수 첫째 자리까지 반올림
    // floor($rounded) === $rounded 는 소수부가 0인 정수인지 확인하는 표현입니다.
    return floor($rounded) === $rounded ? (string) (int) $rounded : number_format($rounded, 1, '.', '');
}

// 식사 기록 폼에서 넘어온 데이터를 검증·계산해 Oracle food_entries 테이블에 저장합니다.
function saveFood(OracleDatabase $db, array $catalog, array $fields, string $owner, DateTimeImmutable $now): void
{
    $key = input($fields, 'food'); // <select name="food">에서 선택된 메뉴 ID 또는 'custom'

    if ($key === 'custom') {
        // 1) '직접 입력'인 경우: 음식 이름, 100g당 칼로리, 먹은 양(g)을 모두 사용자가 입력합니다.
        $grams = decimalInput($fields, 'grams', 0.1, 5000, '먹은 양을 0.1~5,000g 범위로 입력해 주세요.');
        $name = requiredText($fields, 'food_name', 100, '음식 이름을 1~100자로 입력해 주세요.');
        $kcalPer100g = decimalInput($fields, 'kcal_per_100g', 0, 999, '100g당 칼로리를 0~999kcal 범위로 입력해 주세요.');
        $storedGrams = formatDecimal($grams);
        $storedKcalPer100g = formatDecimal($kcalPer100g);
        $calories = (int) round($grams * $kcalPer100g / 100); // 총 칼로리 = 그램 × 100g당 칼로리 ÷ 100
    } elseif (isset($catalog[$key])) {
        // 2) DB 카탈로그($catalog)에 등록된 음식인 경우
        $item = $catalog[$key];
        if (($item['mode'] ?? 'grams') === 'serving') {
            // 2-A) 프랜차이즈 배달 음식(serving 모드): 그램 대신 수량(0.1~10)만 입력받아 자동 계산합니다.
            $servings = decimalInput($fields, 'servings', 0.1, 10, '먹은 수량을 0.1~10 범위로 입력해 주세요.');
            $servingsLabel = formatDecimal($servings);
            // 기록 목록에 수량이 보이도록 이름 뒤에 '(1개)', '(0.5마리)' 등을 붙입니다.
            $name = sprintf('%s (%s%s)', $item['name'], $servingsLabel, $item['unit']);
            $storedGrams = formatDecimal($item['grams'] * $servings);       // 공식 1단위 중량 × 수량
            $storedKcalPer100g = formatDecimal((float) $item['kcal_per_100g']);
            $calories = (int) round($item['kcal'] * $servings);             // 공식 1단위 열량 × 수량
        } else {
            // 2-B) 기본 식품(grams 모드): 사용자가 입력한 그램 수로 비례 계산합니다.
            $grams = decimalInput($fields, 'grams', 0.1, 5000, '먹은 양을 0.1~5,000g 범위로 입력해 주세요.');
            $name = $item['name'];
            $storedGrams = formatDecimal($grams);
            $storedKcalPer100g = formatDecimal((float) $item['kcal_per_100g']);
            $calories = (int) round($grams * $item['kcal_per_100g'] / 100);
        }
    } else {
        // 선택되지 않았거나 DB에 없는 잘못된 키인 경우 예외를 던집니다.
        throw new InvalidArgumentException('음식을 선택하거나 직접 입력해 주세요.');
    }

    // 검증·계산된 값을 food_entries 테이블에 INSERT 합니다. (:p1 ~ :p8은 바인딩 자리표시자)
    $db->execute(
        'INSERT INTO food_entries (id, owner_id, record_date, food_name, grams, kcal_per_100g, calories, created_at)
         VALUES (:p1, :p2, :p3, :p4, :p5, :p6, :p7, :p8)',
        [
            shortId(),                       // :p1 고유 기록 ID (12자)
            $owner,                          // :p2 작성자 회원 ID
            $now->format('Y-m-d'),           // :p3 오늘 날짜 (한국 시간 YYYY-MM-DD)
            $name,                           // :p4 음식 이름
            $storedGrams,                    // :p5 먹은 중량(g)
            $storedKcalPer100g,              // :p6 100g당 칼로리
            (string) $calories,              // :p7 총 섭취 칼로리
            $now->format('Y-m-d H:i:s.u'),   // :p8 마이크로초 포함 생성 시각 (정렬용)
        ]
    );
}

// 운동 기록을 검증하고 예상 소모 칼로리를 계산해 exercise_entries 테이블에 저장합니다.
function saveExercise(OracleDatabase $db, array $catalog, array $fields, string $owner, DateTimeImmutable $now): void
{
    $activity = input($fields, 'activity'); // 선택된 운동 키 (예: 'walk', 'run')
    if (!isset($catalog[$activity])) {
        throw new InvalidArgumentException('운동 종류를 선택해 주세요.');
    }

    // 배열 구조 분해 할당: $catalog[$activity]의 0번을 $name에, 1번을 $met에 바로 담습니다.
    [$name, $met] = $catalog[$activity];
    $minutes = decimalInput($fields, 'minutes', 1, 1440, '운동 시간을 1~1,440분 범위의 정수로 입력해 주세요.');
    // 소수점이 섞인 분(예: 15.5분)은 거부합니다.
    if (floor($minutes) !== $minutes) {
        throw new InvalidArgumentException('운동 시간은 분 단위 정수로 입력해 주세요.');
    }
    $weight = decimalInput($fields, 'weight', 1, 500, '체중을 1~500kg 범위로 입력해 주세요.');

    // 운동 기록을 DB에 저장합니다. (소모량 공식: MET × 3.5 × 체중 ÷ 200 × 운동 시간)
    $db->execute(
        'INSERT INTO exercise_entries (id, owner_id, record_date, activity, minutes, weight_kg, met, calories, created_at)
         VALUES (:p1, :p2, :p3, :p4, :p5, :p6, :p7, :p8, :p9)',
        [
            shortId(),                                                         // :p1 기록 ID
            $owner,                                                            // :p2 회원 ID
            $now->format('Y-m-d'),                                             // :p3 기록 날짜
            $name,                                                             // :p4 운동 이름
            (string) (int) $minutes,                                           // :p5 운동 시간(분)
            formatDecimal($weight),                                            // :p6 체중(kg)
            formatDecimal((float) $met),                                       // :p7 MET 강도값
            (string) (int) round($met * 3.5 * $weight / 200 * $minutes),       // :p8 예상 소모 칼로리
            $now->format('Y-m-d H:i:s.u'),                                     // :p9 생성 시각
        ]
    );
}

// 공개 문의사항 제목(최대 100자)과 본문(최대 2,000자)을 검증해 inquiries 테이블에 저장합니다.
function saveInquiry(OracleDatabase $db, array $fields, string $owner, DateTimeImmutable $now): void
{
    $title = requiredText($fields, 'title', 100, '제목을 1~100자로 입력해 주세요.');
    $body = requiredText($fields, 'body', 2000, '문의 내용을 1~2,000자로 입력해 주세요.');

    $db->execute(
        'INSERT INTO inquiries (id, owner_id, title, body, created_at) VALUES (:p1, :p2, :p3, :p4, :p5)',
        [shortId(), $owner, $title, $body, $now->format('Y-m-d H:i:s.u')]
    );
}

// 오늘 기록 1건을 삭제합니다. 타인의 기록이나 과거 기록이 삭제되지 않도록 owner_id와 record_date를 함께 검사합니다.
function removeEntry(OracleDatabase $db, string $page, string $id, string $owner, string $date): void
{
    // ID 형식이 12자(신규) 또는 32자(초기 레거시) 16진수인지 먼저 검증합니다.
    if (!preg_match('/\A(?:[a-f0-9]{12}|[a-f0-9]{32})\z/', $id)) {
        throw new InvalidArgumentException('삭제할 기록을 찾을 수 없습니다.');
    }

    // 현재 페이지에 따라 삭제할 테이블 이름을 결정합니다. (외부 입력이 아닌 고정 문자열 2개 중 선택)
    $table = $page === 'food' ? 'food_entries' : 'exercise_entries';
    $deleted = $db->execute(
        "DELETE FROM {$table} WHERE id = :p1 AND owner_id = :p2 AND record_date = :p3",
        [$id, $owner, $date]
    );
    // 삭제된 행이 0건이면 해당 기록이 없거나 본인 소유가 아니라는 뜻입니다.
    if ($deleted === 0) {
        throw new InvalidArgumentException('삭제할 기록을 찾을 수 없습니다.');
    }
}

// 특정 사용자($owner)의 특정 날짜($date) 식사 기록과 운동 기록을 최신순으로 조회해 [식사배열, 운동배열]로 반환합니다.
function dayEntries(OracleDatabase $db, string $owner, string $date): array
{
    $food = $db->queryAll(
        'SELECT id, food_name, grams, kcal_per_100g, calories FROM food_entries
         WHERE owner_id = :p1 AND record_date = :p2 ORDER BY created_at DESC, id DESC',
        [$owner, $date]
    );

    $exercise = $db->queryAll(
        'SELECT id, activity, minutes, calories FROM exercise_entries
         WHERE owner_id = :p1 AND record_date = :p2 ORDER BY created_at DESC, id DESC',
        [$owner, $date]
    );

    return [$food, $exercise];
}
