<?php

declare(strict_types=1);

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function input(array $fields, string $name): string
{
    return is_string($fields[$name] ?? null) ? trim($fields[$name]) : '';
}

function requiredText(array $fields, string $name, int $maxLength, string $message): string
{
    $value = input($fields, $name);
    if ($value === '' || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > $maxLength) {
        throw new InvalidArgumentException($message);
    }

    return $value;
}

function decimalInput(array $fields, string $name, float $min, float $max, string $message): float
{
    $value = input($fields, $name);
    if (!preg_match('/\A[0-9]{1,4}(?:\.[0-9])?\z/', $value) || (float) $value < $min || (float) $value > $max) {
        throw new InvalidArgumentException($message);
    }

    return (float) $value;
}

function shortId(): string
{
    return bin2hex(random_bytes(6));
}

function formatDecimal(float $value): string
{
    $rounded = round($value, 1);
    return floor($rounded) === $rounded ? (string) (int) $rounded : number_format($rounded, 1, '.', '');
}

function saveFood(PDO $db, array $catalog, array $fields, string $owner, DateTimeImmutable $now): void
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

    $statement = $db->prepare(
        'INSERT INTO food_entries (id, owner_id, record_date, food_name, grams, kcal_per_100g, calories, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([
        shortId(), $owner, $now->format('Y-m-d'), $name,
        $storedGrams, $storedKcalPer100g, (string) $calories, $now->format('Y-m-d H:i:s.u'),
    ]);
}

function saveExercise(PDO $db, array $catalog, array $fields, string $owner, DateTimeImmutable $now): void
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

    $statement = $db->prepare(
        'INSERT INTO exercise_entries (id, owner_id, record_date, activity, minutes, weight_kg, met, calories, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([
        shortId(), $owner, $now->format('Y-m-d'), $name, (int) $minutes,
        $weight, $met, (int) round($met * 3.5 * $weight / 200 * $minutes), $now->format('Y-m-d H:i:s.u'),
    ]);
}

function saveInquiry(PDO $db, array $fields, string $owner, DateTimeImmutable $now): void
{
    $title = requiredText($fields, 'title', 100, '제목을 1~100자로 입력해 주세요.');
    $body = requiredText($fields, 'body', 2000, '문의 내용을 1~2,000자로 입력해 주세요.');

    $statement = $db->prepare('INSERT INTO inquiries (id, owner_id, title, body, created_at) VALUES (?, ?, ?, ?, ?)');
    $statement->execute([shortId(), $owner, $title, $body, $now->format('Y-m-d H:i:s.u')]);
}

function removeEntry(PDO $db, string $page, string $id, string $owner, string $date): void
{
    if (!preg_match('/\A(?:[a-f0-9]{12}|[a-f0-9]{32})\z/', $id)) {
        throw new InvalidArgumentException('삭제할 기록을 찾을 수 없습니다.');
    }

    $table = $page === 'food' ? 'food_entries' : 'exercise_entries';
    $statement = $db->prepare("DELETE FROM {$table} WHERE id = ? AND owner_id = ? AND record_date = ?");
    $statement->execute([$id, $owner, $date]);
    if ($statement->rowCount() === 0) {
        throw new InvalidArgumentException('삭제할 기록을 찾을 수 없습니다.');
    }
}

function dayEntries(PDO $db, string $owner, string $date): array
{
    $food = $db->prepare(
        'SELECT id, food_name, grams, kcal_per_100g, calories FROM food_entries
         WHERE owner_id = ? AND record_date = ? ORDER BY created_at DESC, id DESC'
    );
    $food->execute([$owner, $date]);

    $exercise = $db->prepare(
        'SELECT id, activity, minutes, calories FROM exercise_entries
         WHERE owner_id = ? AND record_date = ? ORDER BY created_at DESC, id DESC'
    );
    $exercise->execute([$owner, $date]);

    return [$food->fetchAll(PDO::FETCH_ASSOC), $exercise->fetchAll(PDO::FETCH_ASSOC)];
}
