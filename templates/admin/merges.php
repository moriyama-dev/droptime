<?php

declare(strict_types=1);

use DropTime\Support\Clock;
use DropTime\Support\Lang;
use DropTime\Support\View;

/** @var list<array<string, mixed>> $candidates このページに出す判定待ち（効く順に並んでいる） */
/** @var int $total 判定待ちの総数 */
/** @var int $page */
/** @var int $pages */
/** @var int $perPage */
/** @var list<array<string, mixed>> $merges */
/** @var array{type: string, message: string}|null $flash */
/** @var DropTime\Support\View $view */
$e = static fn (mixed $v): string => View::e($v);
$t = static fn (string $k, mixed ...$a): string => View::e(Lang::t($k, ...$a));

$who = static function (array $row, string $prefix) use ($e): string {
    $parts = [];
    $parts[] = '<strong>' . $e($row[$prefix . '_name']) . '</strong>';
    $parts[] = $row[$prefix . '_birth'] !== null
        ? $e(Lang::t('common.born', (int) $row[$prefix . '_birth']))
        : $e(Lang::t('mg.birth_unknown'));
    $parts[] = $row[$prefix . '_team'] !== null ? $e($row[$prefix . '_team']) : $e(Lang::t('mg.team_unknown'));
    $parts[] = $e(Lang::t('mg.results_count', (int) $row[$prefix . '_results']));

    return implode(' ・ ', $parts);
};
?>
<p class="breadcrumb"><a href="<?= $view->url('admin.home') ?>"><?= $t('imp.back') ?></a></p>
<h1 class="page-title"><?= $t('mg.title') ?></h1>

<?php if ($flash !== null) : ?>
    <p class="alert alert--<?= $e($flash['type']) ?>" role="alert"><?= $e($flash['message']) ?></p>
<?php endif; ?>

<section class="panel">
    <h2 class="panel__title"><?= $t('mg.pending_title', $total) ?></h2>
    <p class="panel__note"><?= $t('mg.pending_note') ?></p>
    <?php if ($total > $perPage) : ?>
        <p class="panel__note"><?= $t('mg.order_note') ?></p>
        <p class="pager__range time"><?= $t('mg.page', ($page - 1) * $perPage + 1, ($page - 1) * $perPage + count($candidates), $total) ?></p>
    <?php endif; ?>

    <?php if ($candidates === []) : ?>
        <p class="empty"><?= $t('mg.none') ?></p>
    <?php else : ?>
        <?php foreach ($candidates as $candidate) : ?>
            <div class="merge-card">
                <?php if ((int) $candidate['is_fav'] === 1 || (int) $candidate['is_club'] === 1) : ?>
                    <p class="merge-card__tags">
                        <?php if ((int) $candidate['is_fav'] === 1) : ?><span class="badge badge--ok"><?= $t('mg.tag_fav') ?></span><?php endif; ?>
                        <?php if ((int) $candidate['is_club'] === 1) : ?><span class="badge"><?= $t('mg.tag_club') ?></span><?php endif; ?>
                    </p>
                <?php endif; ?>
                <p class="merge-card__reason"><?= $e($candidate['reason']) ?></p>
                <dl class="merge-card__pair">
                    <div>
                        <dt><?= $t('mg.side_a') ?></dt>
                        <dd><a href="<?= $view->url('swimmers.show', ['swimmer' => (int) $candidate['a_id']]) ?>"><?= $who($candidate, 'a') ?></a></dd>
                    </div>
                    <div>
                        <dt><?= $t('mg.side_b') ?></dt>
                        <dd><a href="<?= $view->url('swimmers.show', ['swimmer' => (int) $candidate['b_id']]) ?>"><?= $who($candidate, 'b') ?></a></dd>
                    </div>
                </dl>
                <?php // 「同一人物」と「別人」は押し間違えないよう、両端に離す。 ?>
                <div class="button-row button-row--split">
                    <form method="post" action="<?= $view->url('admin.merges.commit', ['candidate' => (int) $candidate['id']]) ?>">
                        <?= DropTime\Http\Csrf::field() ?>
                        <input type="hidden" name="keep" value="b">
                        <button type="submit" class="button button--small"><?= $t('mg.same_b') ?></button>
                    </form>
                    <form method="post" action="<?= $view->url('admin.merges.commit', ['candidate' => (int) $candidate['id']]) ?>">
                        <?= DropTime\Http\Csrf::field() ?>
                        <input type="hidden" name="keep" value="a">
                        <button type="submit" class="button button--quiet button--small"><?= $t('mg.keep_a') ?></button>
                    </form>
                    <form class="button-row__end" method="post" action="<?= $view->url('admin.merges.dismiss', ['candidate' => (int) $candidate['id']]) ?>">
                        <?= DropTime\Http\Csrf::field() ?>
                        <button type="submit" class="button button--quiet button--small"><?= $t('mg.different') ?></button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>

        <?php if ($pages > 1) : ?>
            <nav class="pager" aria-label="<?= $t('mg.pending_title', $total) ?>">
                <?php if ($page > 1) : ?>
                    <a class="button button--quiet button--small" href="<?= $view->url('admin.merges') ?>?page=<?= $page - 1 ?>"><?= $t('mg.prev', $perPage) ?></a>
                <?php else : ?>
                    <span></span>
                <?php endif; ?>
                <span class="pager__now time"><?= $page ?> / <?= $pages ?></span>
                <?php if ($page < $pages) : ?>
                    <a class="button button--quiet button--small" href="<?= $view->url('admin.merges') ?>?page=<?= $page + 1 ?>"><?= $t('mg.next', $perPage) ?></a>
                <?php else : ?>
                    <span></span>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>

<section class="panel">
    <h2 class="panel__title"><?= $t('mg.history_title') ?></h2>
    <?php if ($merges === []) : ?>
        <p class="empty"><?= $t('mg.history_none') ?></p>
    <?php else : ?>
        <ul class="list">
            <?php foreach ($merges as $merge) : ?>
                <?php $removed = json_decode((string) $merge['removed_json'], true); ?>
                <li class="list__item list__item--row">
                    <span>
                        <?= $e(is_array($removed) ? ($removed['full_name'] ?? '?') : '?') ?>
                        → <?= $e($merge['kept_name']) ?>
                        <span class="list__meta time"><?= $e(Clock::toLocal((string) $merge['merged_at'])->format('Y-m-d H:i')) ?></span>
                    </span>
                    <?php if ($merge['undone_at'] === null) : ?>
                        <?php // 1 回押しただけでは取り消さない。開いてから、もう一度押す。 ?>
                        <details class="confirm">
                            <summary class="confirm__summary"><?= $t('mg.undo') ?>…</summary>
                            <form class="confirm__body" method="post" action="<?= $view->url('admin.merges.undo', ['merge' => (int) $merge['id']]) ?>">
                                <?= DropTime\Http\Csrf::field() ?>
                                <button type="submit" class="button button--danger button--small"><?= $t('mg.undo_confirm') ?></button>
                            </form>
                        </details>
                    <?php else : ?>
                        <span class="badge"><?= $t('mg.undone') ?></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
