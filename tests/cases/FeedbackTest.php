<?php

declare(strict_types=1);

use DropTime\Feedback\FeedbackAlert;
use DropTime\Feedback\FeedbackForm;
use DropTime\Support\Lang;
use DropTime\Tests\Assert;

/*
 * 設定の「ご意見を送る」の入力の確かめと、管理者の携帯へ送る知らせの文面。
 */

return [
    '気持ちが選ばれていなければ受け付けない' => static function (): void {
        Assert::null(FeedbackForm::parse([]));
        Assert::null(FeedbackForm::parse(['mood' => '0']));
        Assert::null(FeedbackForm::parse(['mood' => '6']));
        Assert::null(FeedbackForm::parse(['mood' => ['5']]));
    },
    '気持ちだけでも送れる' => static function (): void {
        Assert::same(
            ['mood' => 5, 'category' => null, 'screen' => null, 'message' => null],
            FeedbackForm::parse(['mood' => '5', 'category' => '', 'screen' => '', 'message' => "  \n "])
        );
    },
    '決まった種類・画面だけを残す' => static function (): void {
        $form = FeedbackForm::parse(['mood' => '2', 'category' => 'feature', 'screen' => 'scores']);
        Assert::same('feature', $form['category'] ?? null);
        Assert::same('scores', $form['screen'] ?? null);

        $form = FeedbackForm::parse(['mood' => '2', 'category' => '<script>', 'screen' => 'admin']);
        Assert::null($form['category'] ?? null);
        Assert::null($form['screen'] ?? null);
    },
    '文章は制御文字を除き、長さを切る' => static function (): void {
        $form = FeedbackForm::parse(['mood' => '3', 'message' => "a\x00b\r\nc\td"]);
        Assert::same("ab\nc\td", $form['message'] ?? null);

        $form = FeedbackForm::parse(['mood' => '3', 'message' => str_repeat('あ', FeedbackForm::MAX_MESSAGE + 50)]);
        Assert::same(FeedbackForm::MAX_MESSAGE, mb_strlen((string) ($form['message'] ?? '')));
    },
    '端末は大まかな種類だけ' => static function (): void {
        Assert::same('ios', FeedbackForm::device('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)'));
        Assert::same('android', FeedbackForm::device('Mozilla/5.0 (Linux; Android 14; Pixel 8)'));
        Assert::same('pc', FeedbackForm::device('Mozilla/5.0 (Windows NT 10.0; Win64; x64)'));
        Assert::same('pc', FeedbackForm::device(''));
    },
    '1 時間より前に送ったものは数えない' => static function (): void {
        Assert::same([9000, 12000], FeedbackForm::recent([1000, 5000, 9000, 12000], 12000));
    },
    '知らせ: 1 件なら気持ちと種類と文章の始め' => static function (): void {
        Lang::init('ja');
        $payload = FeedbackAlert::payload([['id' => 1, 'mood' => 5, 'category' => 'feature', 'message' => "グラフを\n大きくしたい"]], '/app');
        Assert::same('ご意見が届きました（😍・こんな機能がほしい）', $payload['title'] ?? null);
        Assert::same('グラフを 大きくしたい', $payload['body'] ?? null);
        Assert::same('/app/admin/feedback', $payload['url'] ?? null);
    },
    '知らせ: 複数なら件数と最新のもの・長い文章は切る' => static function (): void {
        Lang::init('ja');
        $payload = FeedbackAlert::payload([
            ['id' => 1, 'mood' => 1, 'category' => null, 'message' => null],
            ['id' => 2, 'mood' => 3, 'category' => null, 'message' => str_repeat('x', 100)],
        ], '');
        Assert::same('ご意見が 2 件届きました（最新: 😐）', $payload['title'] ?? null);
        Assert::same(str_repeat('x', 60) . '…', $payload['body'] ?? null);
    },
    '知らせ: 文章が無ければ、その旨を書く・届いていなければ送らない' => static function (): void {
        Lang::init('en');
        $payload = FeedbackAlert::payload([['id' => 1, 'mood' => 4, 'category' => null, 'message' => null]], '');
        Assert::same('(no text)', $payload['body'] ?? null);
        Assert::null(FeedbackAlert::payload([], ''));
    },
];
