<?php
// ============================================================================
// 식사 기록 / 운동 기록 공용 본문 템플릿
// 좌측: 입력 폼 (빠른 선택, 음식/운동 선택, 수량/그램/시간·체중 입력, 예상 칼로리 미리보기)
// 우측: 오늘 저장된 기록 목록과 삭제 버튼
// ============================================================================

$isFood = $page === 'food';                                // 현재 식사 기록 화면인지 여부
$entries = $isFood ? $foodEntries : $exerciseEntries;      // 우측 목록에 보여줄 오늘 기록 배열
$selectedFoodKey = $isFood ? input($fields, 'food') : '';  // 폼 검증 실패 후 복원할 선택 음식 ID
// 선택된 ID가 DB 카탈로그($foods) 안에 존재하면 해당 음식 정보를 꺼냅니다.
$selectedFood = $selectedFoodKey !== '' && isset($foods[$selectedFoodKey]) ? $foods[$selectedFoodKey] : null;
// 선택된 음식이 수량 기반(배달 음식)인지 여부
$isServingFood = $selectedFood !== null && ($selectedFood['mode'] ?? 'grams') === 'serving';
?>
<div class="work-area">
    <section class="panel" aria-labelledby="new-entry">
        <div class="panel-header">
            <h2 id="new-entry"><?= $isFood ? '음식 추가' : '운동 추가' ?></h2>
        </div>
        <?php // data-estimate 속성을 app.js가 감지해 실시간 칼로리 계산과 입력 전환을 연결합니다. ?>
        <form class="entry-form" method="post" action="<?= escape($pageUrl) ?>" data-estimate="<?= $isFood ? 'food' : 'exercise' ?>">
            <input type="hidden" name="token" value="<?= escape($formToken) ?>">
            <input type="hidden" name="intent" value="add">
            <?php // 빠른 선택 버튼 영역 (초기 hidden 상태이고, app.js가 실행되면 화면에 표시됩니다.) ?>
            <div class="quick-choices" aria-label="빠른 선택" role="group" data-quick-choices hidden>
                <?php
                // 식사 화면에서는 DB의 food_items에 실제로 존재하는 항목만 array_intersect_key()로 골라 버튼으로 만듭니다.
                $choices = $isFood
                    ? array_intersect_key([
                        'f001' => '흰쌀밥',
                        'f003' => '삶은 달걀',
                        'f009' => '허니콤보',
                        'f012' => '포테이토 피자',
                        'f015' => '빅맥',
                        'f023' => '에그마요',
                    ], $foods)
                    : ['walk' => '걷기', 'run' => '달리기', 'weights' => '근력 운동'];
                ?>
                <?php foreach ($choices as $key => $choice): ?>
                    <button class="quick-choice" type="button" data-choice="<?= escape($key) ?>" aria-pressed="false"><?= escape($choice) ?></button>
                <?php endforeach; ?>
            </div>
            <?php // [식사 기록 입력 필드] ?>
            <?php if ($isFood): ?>
                <div class="field">
                    <label for="entry-food">음식</label>
                    <select id="entry-food" name="food" required>
                        <option value="">음식을 선택해 주세요</option>
                        <?php // Oracle 프로시저에서 읽어온 카테고리($foodGroups)별로 <optgroup>을 묶어 옵션을 출력합니다. ?>
                        <?php foreach ($foodGroups as $groupKey => $groupLabel): ?>
                            <optgroup label="<?= escape($groupLabel) ?>">
                                <?php foreach ($foods as $key => $item): ?>
                                    <?php // 현재 카테고리에 속하지 않는 메뉴는 건너뜁니다. ?>
                                    <?php if ($item['group'] !== $groupKey) {
                                        continue;
                                    } ?>
                                    <?php // 배달 음식(serving 모드): app.js가 즉시 계산할 수 있도록 공식 열량·단위·프리셋을 data-* 속성에 담아둡니다. ?>
                                    <?php if ($item['mode'] === 'serving'): ?>
                                        <option
                                            value="<?= escape($key) ?>"
                                            data-mode="serving"
                                            data-serving-kcal="<?= escape((string) $item['kcal']) ?>"
                                            data-unit="<?= escape($item['unit']) ?>"
                                            data-default-servings="<?= escape((string) $item['default_servings']) ?>"
                                            data-presets="<?= escape(implode(',', $item['presets'])) ?>"
                                            data-note="<?= escape($item['note']) ?>"
                                            <?= $selectedFoodKey === $key ? ' selected' : '' ?>
                                        ><?= escape($item['name']) ?> (1<?= escape($item['unit']) ?> · <?= number_format((int) round($item['kcal'])) ?> kcal)</option>
                                    <?php // 기본 식품(grams 모드): 100g당 열량을 data-basis 속성에 담습니다. ?>
                                    <?php else: ?>
                                        <option
                                            value="<?= escape($key) ?>"
                                            data-mode="grams"
                                            data-basis="<?= escape((string) $item['kcal_per_100g']) ?>"
                                            <?= $selectedFoodKey === $key ? ' selected' : '' ?>
                                        ><?= escape($item['name']) ?></option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                        <option value="custom" data-mode="custom"<?= $selectedFoodKey === 'custom' ? ' selected' : '' ?>>직접 입력 (g 기준)</option>
                    </select>
                </div>
                <?php // '직접 입력'을 골랐을 때만 보이는 음식 이름 + 100g당 칼로리 입력 영역 ?>
                <div class="form-grid" data-custom-food<?= $selectedFoodKey === 'custom' ? '' : ' hidden' ?>>
                    <label class="field">
                        <span>음식 이름</span>
                        <input name="food_name" type="text" maxlength="100" placeholder="예: 김밥" value="<?= escape(input($fields, 'food_name')) ?>">
                    </label>
                    <div class="field">
                        <label for="entry-kcal-per-100g">100g당 칼로리</label>
                        <span class="input-unit"><input id="entry-kcal-per-100g" name="kcal_per_100g" type="number" min="0" max="999" step="0.1" inputmode="decimal" placeholder="예: 180" value="<?= escape(input($fields, 'kcal_per_100g')) ?>"><span aria-hidden="true">kcal</span></span>
                    </div>
                </div>
                <?php // 프랜차이즈 배달 음식 선택 시 표시되는 수량(마리/조각/개/잔) 입력 + 빠른 선택 + 출처 안내 영역 ?>
                <div class="field" data-serving-field<?= $isServingFood ? '' : ' hidden' ?>>
                    <label for="entry-servings">먹은 수량</label>
                    <span class="input-unit">
                        <input
                            id="entry-servings"
                            name="servings"
                            type="number"
                            min="0.1"
                            max="10"
                            step="0.1"
                            inputmode="decimal"
                            placeholder="예: 1"
                            value="<?= escape(input($fields, 'servings') ?: ($isServingFood ? (string) $selectedFood['default_servings'] : '')) ?>"
                            <?= $isServingFood ? 'required' : 'disabled' ?>
                        >
                        <span aria-hidden="true" data-serving-unit><?= escape($isServingFood ? $selectedFood['unit'] : '개') ?></span>
                    </span>
                    <div class="quick-choices serving-presets" aria-label="수량 빠른 선택" role="group" data-serving-presets hidden></div>
                    <p class="serving-hint" data-serving-hint><?= escape($isServingFood ? $selectedFood['note'] : '') ?></p>
                </div>
                <?php // 기본 식품 또는 직접 입력 선택 시 표시되는 그램(g) 입력 영역 ?>
                <div class="field" data-grams-field<?= $isServingFood ? ' hidden' : '' ?>>
                    <label for="entry-grams">먹은 양 (g)</label>
                    <span class="input-unit"><input id="entry-grams" name="grams" type="number" min="0.1" max="5000" step="0.1" inputmode="decimal" placeholder="예: 150" value="<?= escape(input($fields, 'grams')) ?>"<?= $isServingFood ? ' disabled' : ' required' ?>><span aria-hidden="true">g</span></span>
                </div>
            <?php // [운동 기록 입력 필드] ?>
            <?php else: ?>
                <div class="field">
                    <label for="entry-activity">운동 종류</label>
                    <select id="entry-activity" name="activity" required>
                        <option value="">운동을 선택해 주세요</option>
                        <?php // $activities 배열(['walk' => ['걷기 (보통 속도)', 3.8], ...])에서 옵션 목록을 생성합니다. ?>
                        <?php foreach ($activities as $key => [$label, $met]): ?>
                            <option value="<?= escape($key) ?>" data-basis="<?= $met ?>"<?= input($fields, 'activity') === $key ? ' selected' : '' ?>><?= escape($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-grid">
                    <div class="field">
                        <label for="entry-minutes">운동 시간 (분)</label>
                        <span class="input-unit"><input id="entry-minutes" name="minutes" type="number" min="1" max="1440" step="1" inputmode="numeric" placeholder="예: 30" value="<?= escape(input($fields, 'minutes')) ?>" required><span aria-hidden="true">분</span></span>
                    </div>
                    <div class="field">
                        <label for="entry-weight">체중 (kg)</label>
                        <span class="input-unit"><input id="entry-weight" name="weight" type="number" min="1" max="500" step="0.1" inputmode="decimal" placeholder="예: 65" value="<?= escape(input($fields, 'weight')) ?>" required><span aria-hidden="true">kg</span></span>
                    </div>
                </div>
            <?php endif; ?>
            <?php // app.js가 입력에 따라 실시간으로 계산 결과를 채워 넣는 예상 칼로리 미리보기 영역 ?>
            <div class="estimate" hidden data-preview>
                <span><?= $isFood ? '예상 섭취 칼로리' : '예상 소모 칼로리' ?></span>
                <strong><output aria-live="polite">—</output> <small>kcal</small></strong>
            </div>
            <?php // DB 연결이 안 됐을 때는 저장 버튼을 비활성화(disabled)합니다. ?>
            <button class="primary-button" type="submit"<?= $databaseReady ? '' : ' disabled' ?>><?= $isFood ? '식사 기록 저장' : '운동 기록 저장' ?><span aria-hidden="true">↗</span></button>
        </form>
        <?php // 칼로리 기준값 출처 안내 문구 ?>
        <?php if ($isFood): ?>
            <p class="source-note">기본 식품은 <a href="https://www.ars.usda.gov/northeast-area/beltsville-md-bhnrc/beltsville-human-nutrition-research-center/methods-and-application-of-food-composition-laboratory/mafcl-site-pages/sr11-sr28/" target="_blank" rel="noopener noreferrer">USDA SR28</a>, 프랜차이즈 배달 음식은 각 브랜드 공식 영양성분 기준입니다. 매장 조리·토핑·소스에 따라 달라질 수 있습니다.</p>
        <?php else: ?>
            <p class="source-note">운동 중 전체 소모량의 추정치입니다. 실제 소모량은 강도와 개인차에 따라 달라집니다. <a href="https://pacompendium.com/" target="_blank" rel="noopener noreferrer">운동 기준값</a></p>
        <?php endif; ?>
    </section>

    <section class="panel history" aria-labelledby="history-title">
        <div class="panel-header">
            <h2 id="history-title">오늘의 기록</h2>
            <?php if ($databaseReady): ?><span class="record-count"><?= count($entries) ?>건</span><?php endif; ?>
        </div>
        <?php // DB 장애 상태 / 오늘 기록 없음 / 기록 목록 3가지 상태로 분기해 표시합니다. ?>
        <?php if (!$databaseReady): ?>
            <p class="empty-state">기록을 표시할 수 없습니다.</p>
        <?php elseif ($entries === []): ?>
            <div class="empty-state">
                <span class="empty-icon" aria-hidden="true"></span>
                <strong><?= $isFood ? '아직 음식 기록이 없어요' : '아직 운동 기록이 없어요' ?></strong>
            </div>
        <?php else: ?>
            <ul class="records">
                <?php // 오늘 저장된 각 기록($entry)을 한 줄씩 리스트로 출력합니다. ?>
                <?php foreach ($entries as $entry): ?>
                    <?php $itemName = $entry[$isFood ? 'food_name' : 'activity']; ?>
                    <li>
                        <div class="record-main">
                            <strong><?= escape($itemName) ?></strong>
                            <span><?= $isFood ? escape($entry['grams']) . 'g · 100g당 ' . escape($entry['kcal_per_100g']) . ' kcal' : escape($entry['minutes']) . '분 · 추정치' ?></span>
                        </div>
                        <strong class="record-calories"><?= number_format((int) $entry['calories']) ?> <small>kcal</small></strong>
                        <?php // 기록 삭제 버튼도 CSRF 토큰과 기록 ID를 포함한 개별 POST 폼으로 전송합니다. ?>
                        <form method="post" action="<?= escape($pageUrl) ?>">
                            <input type="hidden" name="token" value="<?= escape($formToken) ?>">
                            <input type="hidden" name="intent" value="remove">
                            <input type="hidden" name="id" value="<?= escape($entry['id']) ?>">
                            <button class="remove-button" type="submit" aria-label="<?= escape($itemName) ?> 기록 삭제" title="기록 삭제">×</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
