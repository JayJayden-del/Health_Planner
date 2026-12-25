const devRevision = document.querySelector('meta[name="health-planner-development-revision"]').content;
let devChecking = false;
let devSubmitting = false;
let devUpdateNotice;

const devPageURL = new URL(location.href);
if (devPageURL.searchParams.has('_dev')) {
    devPageURL.searchParams.delete('_dev');
    history.replaceState(history.state, '', devPageURL);
}

function hasUnsubmittedInput() {
    return Array.from(document.querySelectorAll('form input:not([type="hidden"]), form textarea, form select'))
        .some(field => !field.disabled && (field === document.activeElement || field.value !== ''));
}

async function checkDevelopmentRevision() {
    if (document.hidden || devChecking || devSubmitting) {
        return;
    }

    devChecking = true;
    const request = new AbortController();
    const timeout = setTimeout(() => request.abort(), 2500);
    try {
        const response = await fetch('api/development-revision.php', {
            cache: 'no-store',
            credentials: 'same-origin',
            signal: request.signal,
        });
        if (!response.ok) {
            return;
        }

        const newest = (await response.text()).trim();
        if (!/^[a-f0-9]{64}$/.test(newest) || newest === devRevision) {
            return;
        }

        if (hasUnsubmittedInput() || devSubmitting) {
            if (!devUpdateNotice) {
                devUpdateNotice = document.createElement('p');
                devUpdateNotice.className = 'development-notice';
                devUpdateNotice.setAttribute('role', 'status');
                devUpdateNotice.textContent = '개발 변경 사항은 입력을 마치고 화면을 이동하면 반영됩니다.';
                document.body.append(devUpdateNotice);
            }
            return;
        }

        devPageURL.searchParams.set('_dev', newest.slice(0, 12));
        location.replace(devPageURL);
    } catch {
        // The next check retries if the development server is restarting.
    } finally {
        clearTimeout(timeout);
        devChecking = false;
    }
}

document.addEventListener('submit', () => { devSubmitting = true; });
document.addEventListener('visibilitychange', checkDevelopmentRevision);
window.addEventListener('pageshow', () => {
    devSubmitting = false;
    checkDevelopmentRevision();
});
window.setInterval(checkDevelopmentRevision, 3500);
