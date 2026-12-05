<?php

declare(strict_types=1);

use DropTime\Feedback\FeedbackForm;
use DropTime\Http\Csrf;
use DropTime\Support\Clock;
use DropTime\Support\Lang;
use DropTime\Support\View;

/**
 * 管理画面の「フィードバック」。届いたご意見の一覧と、届いたことを携帯へ知らせる端末の切り替え。
 * 「この端末」の判定は public/assets/app.js（[data-feedback-alert]）。ブラウザの通知の宛先の SHA-256 を
 * 登録済みの端末と比べ、合えば「やめる」、合わなければ「受け取る」を出す。
 *
 * @var array{type: string, message: string}|null $flash
 * @var list<array<string, mixed>> $items 新しい順。read_at が null のものはこの回に初めて見たもの
 * @var list<array{id: int, hash: string, relay: string, created_at: string}> $targets 知らせる端末
 * @var string $vapidPublic
 * @var DropTime\Support\View $view
 */
$e = static fn (mixed $v): string => View::e($v);
$t = static fn (string $k, mixed ...$a): string => View::e(Lang::t($k, ...$a));
$local = static fn (string $utc): string => Clock::toLocal($utc)->format('Y-m-d H:i');
$hashes = implode(' ', array_map(static fn (array $row): string => $row['hash'], $targets));
?>
<h1 class="page-title"><?= $t('feedback.admin_title') ?></h1>
<p class="breadcrumb"><a href="<?= $view->url('admin.home') ?>"><?= $t('imp.back') ?></a></p>

<?php if ($flash !== null) : ?>
    <p class="alert alert--<?= $e($flash['type']) ?>" role="alert"><?= $e($flash['message']) ?></p>
<?php endif; ?>

<section class="panel panel--highlight" data-feedback-alert data-hashes="<?= $e($hashes) ?>"
    data-text-checking="<?= $t('feedback.admin_alert_checking') ?>"
    data-text-on="<?= $t('feedback.admin_alert_state_on') ?>"
    data-text-off="<?= $t('feedback.admin_alert_state_off') ?>"
    data-text-none="<?= $t('feedback.admin_alert_state_none') ?>"
    data-text-unsupported="<?= $t('feedback.admin_alert_state_unsupported') ?>">
    <h2 class="panel__title"><?= $t('feedback.admin_alert_title') ?></h2>
    <p class="panel__note"><?= $t('feedback.admin_alert_note') ?></p>
    <p class="feedback-alert__state" data-alert-state aria-live="polite"><?= $t('feedback.admin_alert_needs_js') ?></p>
    <form method="post" action="<?= $view->url('admin.feedback.alerts') ?>" data-alert-form hidden>
        <?= Csrf::field() ?>
        <input type="hidden" name="endpoint" value="" data-alert-endpoint>
        <input type="hidden" name="on" value="1" data-alert-on>
        <button type="submit" class="button" data-alert-button
            data-label-on="<?= $t('feedback.admin_alert_on_button') ?>"
            data-label-off="<?= $t('feedback.admin_alert_off_button') ?>"><?= $t('feedback.admin_alert_on_button') ?></button>
    </form>

    <?php if ($targets !== []) : ?>
        <h3 class="feedback-alert__subtitle"><?= $t('feedback.admin_alert_list') ?></h3>
        <ul class="list">
            <?php foreach ($targets as $row) : ?>
                <li class="list__item">
                    <span><?= $t('feedback.admin_alert_device', $row['id'], $row['relay']) ?>
                        <span class="list__meta time"><?= $e($local($row['created_at'])) ?></span></span>
                    <form method="post" action="<?= $view->url('admin.feedback.alerts') ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="subscription" value="<?= (int) $row['id'] ?>">
                        <input type="hidden" name="on" value="0">
                        <button type="submit" class="button button--quiet button--small"><?= $t('feedback.admin_alert_stop') ?></button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?= $view->partial('parent/_app-setup', ['vapidPublic' => $vapidPublic]) ?>

<section class="panel">
    <h2 class="panel__title"><?= $t('feedback.admin_list_title', count($items)) ?></h2>
    <?php if ($items === []) : ?>
        <p class="empty"><?= $t('feedback.admin_none') ?></p>
    <?php else : ?>
        <ul class="feedback-list">
            <?php foreach ($items as $item) : ?>
                <?php
                $mood = (int) $item['mood'];
                $done = $item['done_at'] !== null;
                $tags = [];

                if ($item['category'] !== null && in_array($item['category'], FeedbackForm::CATEGORIES, true)) {
                    $tags[] = Lang::t('feedback.category_' . $item['category']);
                }

                if ($item['screen'] !== null && in_array($item['screen'], FeedbackForm::SCREENS, true)) {
                    $tags[] = Lang::t('feedback.screen_' . $item['screen']);
                }
                ?>
                <li class="feedback-item<?= $done ? ' feedback-item--done' : '' ?>">
                    <div class="feedback-item__head">
                        <span class="feedback-item__mood" title="<?= $t('feedback.mood_' . $mood) ?>"><?= $e(FeedbackForm::MOODS[$mood] ?? '?') ?></span>
                        <span class="feedback-item__meta">
                            <?php if ($item['read_at'] === null) : ?><span class="badge badge--ok"><?= $t('feedback.admin_new') ?></span><?php endif; ?>
                            <?php if ($done) : ?><span class="badge"><?= $t('feedback.admin_done') ?></span><?php endif; ?>
                            <?php foreach ($tags as $tag) : ?><span class="badge"><?= $e($tag) ?></span><?php endforeach; ?>
                            <span class="time"><?= $e($local((string) $item['created_at'])) ?></span>
                        </span>
                    </div>
                    <?php if ($item['message'] !== null && $item['message'] !== '') : ?>
                        <p class="feedback-item__message"><?= nl2br($e($item['message'])) ?></p>
                    <?php else : ?>
                        <p class="feedback-item__message feedback-item__message--empty"><?= $t('feedback.admin_no_message') ?></p>
                    <?php endif; ?>
                    <div class="feedback-item__foot">
                        <span class="list__meta"><?= $t('feedback.admin_info', '#' . (int) $item['id'], Lang::t('feedback.device_' . $item['device']), strtoupper((string) $item['lang']), (string) $item['app_version']) ?></span>
                        <form method="post" action="<?= $view->url('admin.feedback.done', ['feedback' => (int) $item['id']]) ?>">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="done" value="<?= $done ? '0' : '1' ?>">
                            <button type="submit" class="button button--quiet button--small"><?= $done ? $t('feedback.admin_undone_button') : $t('feedback.admin_done_button') ?></button>
                        </form>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
