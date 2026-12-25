<?php

declare(strict_types=1);

// HTML 출력 시 XSS를 방지하기 위해 특수 문자를 이스케이프한다.
function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// GET/POST/COOKIE 배열에서 문자열 값을 안전하게 꺼내 앞뒤 공백을 제거한다.
function input(array $fields, string $name): string
{
    return is_string($fields[$name] ?? null) ? trim($fields[$name]) : '';
}

// 필수 텍스트 입력의 UTF-8 유효성과 최대 글자 수를 검증한다.
function requiredText(array $fields, string $name, int $maxLength, string $message): string
{
    $value = input($fields, $name);
    if ($value === '' || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $maxLength) {
        throw new InvalidArgumentException($message);
    }

    return $value;
}

// 소수점 첫째 자리까지의 양수 숫자 입력과 허용 범위를 검증한다.
function decimalInput(array $fields, string $name, float $min, float $max, string $message): float
{
    $value = input($fields, $name);
    if (!preg_match('/\A[0-9]{1,4}(?:\.[0-9])?\z/', $value) || (float) $value < $min || (float) $value > $max) {
        throw new InvalidArgumentException($message);
    }

    return (float) $value;
}

// 계정 및 일지 레코드용 12자 16진수 고유 ID를 생성한다.
function shortId(): string
{
    return bin2hex(random_bytes(6));
}

// 소수점 첫째 자리로 반올림한 숫자를 불필요한 '.0' 없이 저장용 문자열로 변환한다.
function formatDecimal(float $value): string
{
    $rounded = round($value, 1);
    return floor($rounded) === $rounded ? (string) (int) $rounded : number_format($rounded, 1, '.', '');
}

/**
 * 식사 기록을 계산해 food_entries 테이블에 저장한다.
 * - custom: 사용자가 입력한 음식명·100g당 열량·그램으로 계산
 * - serving 모드(배달 음식): 공식 1단위 중량·열량 × 수량으로 자동 계산
 * - grams 모드(기본 식품): 100g당 열량 × 그램 ÷ 100으로 계산
 */
function saveFood(OracleDatabase $db, array $catalog, array $fields, string $owner, DateTimeImmutable $now): void
{
    $key = input($fields, 'food');

    if ($key === 'custom') {
        $grams = decimalInput($fields, 'grams', 0.1, 5000, '먹은 양을 0.1~5,000g 범위로 입력해 주세요.');
        $name = requiredText($fields, 'food_name', 100, '음식 이름을 1~100자로 입력해 주세요.');
        $kcalPer100g = decimalInput($fields, 'kcal_per_100g', 0, 999, '100g당 칼로리를 0~999kcal 범위로 입력해 주세요.');
        $storedGrams = formatDecimal($grams);
        $storedKcalPer100g = formatDecimal($kcalPer100g);
        $calories = (int) round($grams * $kcalPer100g / 100);
    } elseif (isset($catalog[$key])) {
        $item = $catalog[$key];
        if (($item['mode'] ?? 'grams') === 'serving') {
            $servings = decimalInput($fields, 'servings', 0.1, 10, '먹은 수량을 0.1~10 범위로 입력해 주세요.');
            $servingsLabel = formatDecimal($servings);
            $name = sprintf('%s (%s%s)', $item['name'], $servingsLabel, $item['unit']);
            $storedGrams = formatDecimal($item['grams'] * $servings);
            $storedKcalPer100g = formatDecimal((float) $item['kcal_per_100g']);
            $calories = (int) round($item['kcal'] * $servings);
        } else {
            $grams = decimalInput($fields, 'grams', 0.1, 5000, '먹은 양을 0.1~5,000g 범위로 입력해 주세요.');
            $name = $item['name'];
            $storedGrams = formatDecimal($grams);
            $storedKcalPer100g = formatDecimal((float) $item['kcal_per_100g']);
            $calories = (int) round($grams * $item['kcal_per_100g'] / 100);
        }
    } else {
        throw new InvalidArgumentException('음식을 선택하거나 직접 입력해 주세요.');
    }

    $db->execute(
        'INSERT INTO food_entries (id, owner_id, record_date, food_name, grams, kcal_per_100g, calories, created_at)
         VALUES (:p1, :p2, :p3, :p4, :p5, :p6, :p7, :p8)',
        [
            shortId(), $owner, $now->format('Y-m-d'), $name,
            $storedGrams, $storedKcalPer100g, (string) $calories, $now->format('Y-m-d H:i:s.u'),
        ]
    );
}

// 운동 기록을 검증하고 MET 공식(MET × 3.5 × 체중 ÷ 200 × 운동 시간)으로 예상 소모량을 계산해 저장한다.
function saveExercise(OracleDatabase $db, array $catalog, array $fields, string $owner, DateTimeImmutable $now): void
{
    $activity = input($fields, 'activity');
    if (!isset($catalog[$activity])) {
        throw new InvalidArgumentException('운동 종류를 선택해 주세요.');
    }

    [$name, $met] = $catalog[$activity];
    $minutes = decimalInput($fields, 'minutes', 1, 1440, '운동 시간을 1~1,440분 범위의 정수로 입력해 주세요.');
    if (floor($minutes) !== $minutes) {
        throw new InvalidArgumentException('운동 시간은 분 단위 정수로 입력해 주세요.');
    }
    $weight = decimalInput($fields, 'weight', 1, 500, '체중을 1~500kg 범위로 입력해 주세요.');

    $db->execute(
        'INSERT INTO exercise_entries (id, owner_id, record_date, activity, minutes, weight_kg, met, calories, created_at)
         VALUES (:p1, :p2, :p3, :p4, :p5, :p6, :p7, :p8, :p9)',
        [
            shortId(), $owner, $now->format('Y-m-d'), $name, (string) (int) $minutes,
            formatDecimal($weight), formatDecimal((float) $met),
            (string) (int) round($met * 3.5 * $weight / 200 * $minutes), $now->format('Y-m-d H:i:s.u'),
        ]
    );
}

// 공개 문의사항을 inquiries 테이블(body는 CLOB)에 저장한다.
function saveInquiry(OracleDatabase $db, array $fields, string $owner, DateTimeImmutable $now): void
{
    $title = requiredText($fields, 'title', 100, '제목을 1~100자로 입력해 주세요.');
    $body = requiredText($fields, 'body', 2000, '문의 내용을 1~2,000자로 입력해 주세요.');

    $db->execute(
        'INSERT INTO inquiries (id, owner_id, title, body, created_at) VALUES (:p1, :p2, :p3, :p4, :p5)',
        [shortId(), $owner, $title, $body, $now->format('Y-m-d H:i:s.u')]
    );
}

// 로그인한 사용자 본인의 오늘 날짜 기록만 삭제하도록 owner_id와 record_date를 함께 조건으로 건다.
function removeEntry(OracleDatabase $db, string $page, string $id, string $owner, string $date): void
{
    if (!preg_match('/\A(?:[a-f0-9]{12}|[a-f0-9]{32})\z/', $id)) {
        throw new InvalidArgumentException('삭제할 기록을 찾을 수 없습니다.');
    }

    $table = $page === 'food' ? 'food_entries' : 'exercise_entries';
    $deleted = $db->execute(
        "DELETE FROM {$table} WHERE id = :p1 AND owner_id = :p2 AND record_date = :p3",
        [$id, $owner, $date]
    );
    if ($deleted === 0) {
        throw new InvalidArgumentException('삭제할 기록을 찾을 수 없습니다.');
    }
}

// 특정 날짜의 식사 기록과 운동 기록을 최신순으로 함께 조회한다.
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
