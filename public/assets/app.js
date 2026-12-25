// 식사·운동 기록 폼의 빠른 선택, 배달 음식 수량 모드 전환, 저장 전 예상 칼로리 실시간 계산을 담당한다.
const numberFormat = new Intl.NumberFormat('ko-KR');

// 활성화된 숫자 입력란에서 유효한 실수 값을 읽는다.
function readNumber(input) {
    return input && !input.disabled && input.value !== '' && input.validity.valid ? input.valueAsNumber : null;
}

// 계산된 예상 칼로리를 반올림해 천 단위 쉼표 형식으로 표시한다.
function showCalories(output, calories) {
    output.textContent = Number.isFinite(calories) ? numberFormat.format(Math.round(calories)) : '—';
}

for (const form of document.querySelectorAll('[data-estimate]')) {
    const preview = form.querySelector('[data-preview]');
    const output = preview.querySelector('output');
    const isFood = form.dataset.estimate === 'food';
    const selection = form.elements.namedItem(isFood ? 'food' : 'activity');
    const quickChoices = form.querySelector('[data-quick-choices]');
    const choices = quickChoices.querySelectorAll('[data-choice]');
    let lastFoodKey = null;

    // 배달 음식의 수량 프리셋 버튼(예: 0.5마리, 1마리 / 1~4조각)을 동적으로 생성한다.
    function renderServingPresets(container, input, unit, presetsText) {
        const presets = (presetsText || '').split(',').map(v => v.trim()).filter(Boolean);
        container.replaceChildren();
        if (presets.length === 0) {
            container.hidden = true;
            return;
        }

        const current = readNumber(input);
        for (const preset of presets) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'quick-choice';
            button.textContent = `${preset}${unit}`;
            button.setAttribute('aria-pressed', String(current !== null && Math.abs(current - Number(preset)) < 1e-6));
            button.addEventListener('click', () => {
                input.value = preset;
                update();
            });
            container.append(button);
        }
        container.hidden = false;
    }

    // 현재 선택된 항목과 입력값에 맞춰 입력 필드 표시 상태와 예상 칼로리를 갱신한다.
    function update() {
        for (const choice of choices) {
            choice.setAttribute('aria-pressed', String(choice.dataset.choice === selection.value));
        }
        const selectedOption = selection.selectedOptions[0];
        const basis = selectedOption?.dataset.basis;
        let calories = null;

        if (isFood) {
            const mode = selectedOption?.dataset.mode || (selection.value === 'custom' ? 'custom' : 'grams');
            const isServing = mode === 'serving';
            const custom = mode === 'custom';

            // 직접 입력 필드 제어
            const customFields = form.querySelector('[data-custom-food]');
            const customName = form.elements.namedItem('food_name');
            const customKcal = form.elements.namedItem('kcal_per_100g');
            customFields.hidden = !custom;
            customName.required = custom;
            customKcal.required = custom;
            customName.disabled = !custom;
            customKcal.disabled = !custom;

            // g 입력 필드와 수량 입력 필드를 상호 전환해 HTML5 검증 충돌을 방지한다.
            const gramsField = form.querySelector('[data-grams-field]');
            const gramsInput = form.elements.namedItem('grams');
            gramsField.hidden = isServing;
            gramsInput.disabled = isServing;
            gramsInput.required = !isServing;

            const servingField = form.querySelector('[data-serving-field]');
            const servingsInput = form.elements.namedItem('servings');
            const servingUnit = form.querySelector('[data-serving-unit]');
            const servingHint = form.querySelector('[data-serving-hint]');
            const servingPresets = form.querySelector('[data-serving-presets]');
            servingField.hidden = !isServing;
            servingsInput.disabled = !isServing;
            servingsInput.required = isServing;

            if (isServing) {
                const unit = selectedOption.dataset.unit || '개';
                servingUnit.textContent = unit;
                servingHint.textContent = selectedOption.dataset.note || '';
                // 다른 음식으로 바꿨을 때만 기본 수량을 채우고, 사용자가 직접 입력 중인 값은 덮어쓰지 않는다.
                if (selection.value !== lastFoodKey) {
                    const preserveServerValue = lastFoodKey === null && servingsInput.value !== '';
                    if (!preserveServerValue) {
                        servingsInput.value = selectedOption.dataset.defaultServings || '1';
                    }
                }
                renderServingPresets(servingPresets, servingsInput, unit, selectedOption.dataset.presets);
                const servings = readNumber(servingsInput);
                const servingKcal = Number(selectedOption.dataset.servingKcal);
                if (servings !== null && Number.isFinite(servingKcal)) {
                    calories = servingKcal * servings;
                }
            } else {
                servingPresets.hidden = true;
                const grams = readNumber(gramsInput);
                const kcal = custom ? readNumber(customKcal) : basis === undefined ? null : Number(basis);
                if (grams !== null && kcal !== null) {
                    calories = grams * kcal / 100;
                }
            }
            lastFoodKey = selection.value;
        } else {
            // 운동 소모량 추정 공식: MET × 3.5 × 체중(kg) ÷ 200 × 운동 시간(분)
            const minutes = readNumber(form.elements.namedItem('minutes'));
            const weight = readNumber(form.elements.namedItem('weight'));
            if (basis !== undefined && minutes !== null && weight !== null) {
                calories = Number(basis) * 3.5 * weight / 200 * minutes;
            }
        }

        showCalories(output, calories);
    }

    for (const choice of choices) {
        choice.addEventListener('click', () => {
            selection.value = choice.dataset.choice;
            update();
        });
    }
    quickChoices.hidden = false;
    preview.hidden = false;
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    update();
}
