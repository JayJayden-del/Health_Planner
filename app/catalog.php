<?php

declare(strict_types=1);

// USDA Standard Reference 28, nutrient 208 (kcal per 100 g).
$foods = [
    'rice' => ['흰쌀밥', 130],             // 20045
    'chicken' => ['구운 닭가슴살', 165],    // 05064
    'egg' => ['삶은 달걀', 155],           // 01129
    'banana' => ['바나나', 89],             // 09040
    'apple' => ['사과 (껍질 포함)', 52],   // 09003
    'sweet-potato' => ['구운 고구마', 90],  // 11508
    'milk' => ['전지우유', 61],             // 01077
    'broccoli' => ['삶은 브로콜리', 35],   // 11091
];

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
