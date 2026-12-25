<?php
// ============================================================================
// 공개 문의사항 게시판 본문 템플릿
// 좌측: 문의 작성 폼 (제목·내용) / 우측: 최신순 문의 목록(HTML <details> 아코디언) + 페이지 이동
// ============================================================================
?>
<div class="work-area board-area">
    <section class="panel" id="new-inquiry" aria-labelledby="new-inquiry-title">
        <div class="panel-header">
            <div>
                <h2 id="new-inquiry-title">문의 작성</h2>
                <p id="public-note">게시판에 공개되는 글입니다. 개인정보는 적지 마세요.</p>
            </div>
        </div>
        <?php // 문의 등록 POST 폼 (CSRF 토큰 + intent=add 포함) ?>
        <form class="entry-form" method="post" action="<?= escape($pageUrl) ?>" aria-describedby="public-note">
            <input type="hidden" name="token" value="<?= escape($formToken) ?>">
            <input type="hidden" name="intent" value="add">
            <label class="field">
                <span>제목</span>
                <input name="title" type="text" maxlength="100" placeholder="문의 제목을 입력하세요" value="<?= escape(input($fields, 'title')) ?>" required>
            </label>
            <label class="field">
                <span>문의 내용</span>
                <textarea name="body" rows="6" maxlength="2000" placeholder="궁금한 점이나 개선 의견을 적어 주세요" required><?= escape(input($fields, 'body')) ?></textarea>
            </label>
            <button class="primary-button" type="submit"<?= $databaseReady ? '' : ' disabled' ?>>문의 등록<span aria-hidden="true">↗</span></button>
        </form>
    </section>

    <section class="panel history" aria-labelledby="inquiry-list-title">
        <div class="panel-header">
            <div>
                <h2 id="inquiry-list-title">문의 목록</h2>
                <p>제목을 누르면 내용을 볼 수 있습니다.</p>
            </div>
        </div>
        <?php // DB 장애 / 문의 없음 / 문의 목록 3가지 상태로 나누어 표시합니다. ?>
        <?php if (!$databaseReady): ?>
            <p class="empty-state">문의 목록을 표시할 수 없습니다.</p>
        <?php elseif ($inquiries === []): ?>
            <div class="empty-state">
                <span class="empty-icon" aria-hidden="true"></span>
                <strong><?= $boardPage > 1 ? '이 페이지에는 문의가 없어요' : '아직 등록된 문의가 없어요' ?></strong>
            </div>
        <?php else: ?>
            <div class="inquiry-list">
                <?php // DB에서 가져온 문의 목록(최대 12건)을 <details>/<summary>로 출력해 클릭 시 본문이 펼쳐지게 합니다. ?>
                <?php foreach ($inquiries as $inquiry): ?>
                    <?php // created_at('YYYY-MM-DD HH:MM:SS.uuuuuu')에서 앞 10글자(날짜 부분)만 잘라냅니다. ?>
                    <?php $date = substr($inquiry['created_at'], 0, 10); ?>
                    <details>
                        <summary>
                            <strong><?= escape($inquiry['title']) ?></strong>
                            <time datetime="<?= escape($date) ?>"><?= escape($date) ?></time>
                        </summary>
                        <?php // 본문도 반드시 escape()를 거쳐 HTML/스크립트 삽입(XSS)을 차단합니다. ?>
                        <div class="inquiry-body"><?= escape($inquiry['body']) ?></div>
                    </details>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php // 2페이지 이상이거나 다음 페이지($hasMore)가 존재할 때만 이전/다음 페이지 이동 바를 표시합니다. ?>
        <?php if ($databaseReady && ($boardPage > 1 || $hasMore)): ?>
            <nav class="pagination" aria-label="문의 목록 페이지">
                <?php if ($boardPage > 1): ?><a href="?page=inquiries&amp;p=<?= $boardPage - 1 ?>">이전</a><?php endif; ?>
                <span><?= number_format($boardPage) ?> 페이지</span>
                <?php if ($hasMore): ?><a href="?page=inquiries&amp;p=<?= $boardPage + 1 ?>">다음</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
