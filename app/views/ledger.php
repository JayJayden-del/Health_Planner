<?php
// 식사/운동 기록 공용 뷰: 좌측 입력 폼(기본 식품 g 입력, 배달 음식 수량 자동 계산, 운동 입력)과 우측 오늘 기록 목록을 표시한다.
$isFood = $page === 'food';
$entries = $isFood ? $foodEntries : $exerciseEntries;
$selectedFoodKey = $isFood ? input($fields, 'food') : '';
$selectedFood = $selectedFoodKey !== '' && isset($foods[$selectedFoodKey]) ? $foods[$selectedFoodKey] : null;
$isServingFood = $selectedFood !== null && ($selectedFood['mode'] ?? 'grams') === 'serving';
?>
<div class="work-area">
    <section class="panel" aria-labelledby="new-entry">
        <div class="panel-header">
            <h2 id="new-entry"><?= $isFood ? '음식 추가' : '운동 추가' ?></h2>
        </div>
        <form class="entry-form" method="post" action="<?= escape($pageUrl) ?>" data-estimate="<?= $isFood ? 'food' : 'exercise' ?>">
            <input type="hidden" name="token" value="<?= escape($formToken) ?>">
            <input type="hidden" name="intent" value="add">
            <div class="quick-choices" aria-label="빠른 선택" role="group" data-quick-choices hidden>
                <?php $choices = $isFood
                    ? array_intersect_key([
                        'f001' => '흰쌀밥',
                        'f003' => '삶은 달걀',
                        'f009' => '허니콤보',
                        'f012' => '포테이토 피자',
                        'f015' => '빅맥',
                        'f023' => '에그마요',
                    ], $foods)
                    : ['walk' => '걷기', 'run' => '달리기', 'weights' => '근력 운동']; ?>
                <?php foreach ($choices as $key => $choice): ?>
                    <button class="quick-choice" type="button" data-choice="<?= escape($key) ?>" aria-pressed="false"><?= escape($choice) ?></button>
                <?php endforeach; ?>
            </div>
            <?php if ($isFood): ?>
                <div class="field">
                    <label for="entry-food">음식</label>
                    <select id="entry-food" name="food" required>
                        <option value="">음식을 선택해 주세요</option>
                        <?php foreach ($foodGroups as $groupKey => $groupLabel): ?>
                            <optgroup label="<?= escape($groupLabel) ?>">
                                <?php foreach ($foods as $key => $item): ?>
                                    <?php if ($item['group'] !== $groupKey) {
                                        continue;
                                    } ?>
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
                <div class="field" data-grams-field<?= $isServingFood ? ' hidden' : '' ?>>
                    <label for="entry-grams">먹은 양 (g)</label>
                    <span class="input-unit"><input id="entry-grams" name="grams" type="number" min="0.1" max="5000" step="0.1" inputmode="decimal" placeholder="예: 150" value="<?= escape(input($fields, 'grams')) ?>"<?= $isServingFood ? ' disabled' : ' required' ?>><span aria-hidden="true">g</span></span>
                </div>
            <?php else: ?>
                <div class="field">
                    <label for="entry-activity">운동 종류</label>
                    <select id="entry-activity" name="activity" required>
                        <option value="">운동을 선택해 주세요</option>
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
            <div class="estimate" hidden data-preview>
                <span><?= $isFood ? '예상 섭취 칼로리' : '예상 소모 칼로리' ?></span>
                <strong><output aria-live="polite">—</output> <small>kcal</small></strong>
            </div>
            <button class="primary-button" type="submit"<?= $databaseReady ? '' : ' disabled' ?>><?= $isFood ? '식사 기록 저장' : '운동 기록 저장' ?><span aria-hidden="true">↗</span></button>
        </form>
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
        <?php if (!$databaseReady): ?>
            <p class="empty-state">기록을 표시할 수 없습니다.</p>
        <?php elseif ($entries === []): ?>
            <div class="empty-state">
                <span class="empty-icon" aria-hidden="true"></span>
                <strong><?= $isFood ? '아직 음식 기록이 없어요' : '아직 운동 기록이 없어요' ?></strong>
            </div>
        <?php else: ?>
            <ul class="records">
                <?php foreach ($entries as $entry): ?>
                    <?php $itemName = $entry[$isFood ? 'food_name' : 'activity']; ?>
                    <li>
                        <div class="record-main">
                            <strong><?= escape($itemName) ?></strong>
                            <span><?= $isFood ? escape($entry['grams']) . 'g · 100g당 ' . escape($entry['kcal_per_100g']) . ' kcal' : escape($entry['minutes']) . '분 · 추정치' ?></span>
                        </div>
                        <strong class="record-calories"><?= number_format((int) $entry['calories']) ?> <small>kcal</small></strong>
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
