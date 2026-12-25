// 개발 환경 자동 새로고침 스크립트: 약 3.5초마다 서버 리비전 해시를 확인해 코드 변경을 반영한다.
const devRevision = document.querySelector('meta[name="health-planner-development-revision"]').content;
let devChecking = false;
let devSubmitting = false;
let devUpdateNotice;

// 캐시 우회용 임시 쿼리 파라미터(_dev)는 주소창에서 정리한다.
const devPageURL = new URL(location.href);
if (devPageURL.searchParams.has('_dev')) {
    devPageURL.searchParams.delete('_dev');
    history.replaceState(history.state, '', devPageURL);
}

// 사용자가 입력 중인 폼 값이 있으면 새로고침으로 입력이 날아가지 않도록 감지한다.
function hasUnsubmittedInput() {
    return Array.from(document.querySelectorAll('form input:not([type="hidden"]), form textarea, form select'))
        .some(field => !field.disabled && (field === document.activeElement || field.value !== ''));
}

// 서버의 최신 개발 리비전과 현재 페이지 리비전을 비교해 필요 시 새로고침 또는 안내 배너를 표시한다.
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

        // 작성 중인 입력이 있으면 화면을 유지하고 하단에 안내 문구만 띄운다.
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
        // 개발 서버가 재시작 중이면 다음 주기에 다시 확인한다.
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
