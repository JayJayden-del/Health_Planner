<?php // 공개 문의사항 작성 폼과 접고 펼칠 수 있는 문의 목록(페이지네이션 포함)을 표시한다. ?>
<div class="work-area board-area">
    <section class="panel" id="new-inquiry" aria-labelledby="new-inquiry-title">
        <div class="panel-header">
            <div>
                <h2 id="new-inquiry-title">문의 작성</h2>
                <p id="public-note">게시판에 공개되는 글입니다. 개인정보는 적지 마세요.</p>
            </div>
        </div>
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
        <?php if (!$databaseReady): ?>
            <p class="empty-state">문의 목록을 표시할 수 없습니다.</p>
        <?php elseif ($inquiries === []): ?>
            <div class="empty-state">
                <span class="empty-icon" aria-hidden="true"></span>
                <strong><?= $boardPage > 1 ? '이 페이지에는 문의가 없어요' : '아직 등록된 문의가 없어요' ?></strong>
            </div>
        <?php else: ?>
            <div class="inquiry-list">
                <?php foreach ($inquiries as $inquiry): ?>
                    <?php $date = substr($inquiry['created_at'], 0, 10); ?>
                    <details>
                        <summary>
                            <strong><?= escape($inquiry['title']) ?></strong>
                            <time datetime="<?= escape($date) ?>"><?= escape($date) ?></time>
                        </summary>
                        <div class="inquiry-body"><?= escape($inquiry['body']) ?></div>
                    </details>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($databaseReady && ($boardPage > 1 || $hasMore)): ?>
            <nav class="pagination" aria-label="문의 목록 페이지">
                <?php if ($boardPage > 1): ?><a href="?page=inquiries&amp;p=<?= $boardPage - 1 ?>">이전</a><?php endif; ?>
                <span><?= number_format($boardPage) ?> 페이지</span>
                <?php if ($hasMore): ?><a href="?page=inquiries&amp;p=<?= $boardPage + 1 ?>">다음</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
