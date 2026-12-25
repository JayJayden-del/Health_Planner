const numberFormat = new Intl.NumberFormat('ko-KR');

function readNumber(input) {
    return input.value !== '' && input.validity.valid ? input.valueAsNumber : null;
}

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

    function update() {
        for (const choice of choices) {
            choice.setAttribute('aria-pressed', String(choice.dataset.choice === selection.value));
        }
        const basis = selection.selectedOptions[0]?.dataset.basis;
        let calories = null;

        if (isFood) {
            const fields = form.querySelector('[data-custom-food]');
            const custom = selection.value === 'custom';
            const customName = form.elements.namedItem('food_name');
            const customKcal = form.elements.namedItem('kcal_per_100g');
            fields.hidden = !custom;
            customName.required = custom;
            customKcal.required = custom;
            customName.disabled = !custom;
            customKcal.disabled = !custom;

            const grams = readNumber(form.elements.namedItem('grams'));
            const kcal = custom ? readNumber(customKcal) : basis === undefined ? null : Number(basis);
            if (grams !== null && kcal !== null) {
                calories = grams * kcal / 100;
            }
        } else {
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
