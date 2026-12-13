<?php

declare(strict_types=1);

use DropTime\Fetch\HostMeetPages;
use DropTime\Fetch\MeetImport;
use DropTime\Parser\HyTek\HyTekMeetProgramParser;
use DropTime\Repository\RacePlanRepository;
use DropTime\Tests\Assert;

/*
 * 主催クラブの大会ページ（GoMotion の meets--events）からの組分け表の取得と、組分け表の開始予定時刻の扱い。
 * HTML は実物の形を縮めたもの（クラブ名は架空）。
 */

$list = <<<'HTML'
<a href="/team/zorc/page/meets--events">MEETS &amp; EVENTS</a>
<a href="/team/zorc/page/meets--events/2026-27-meet-schedule">2026-27 MEET SCHEDULE</a>
<a href="https://www.gomotionapp.com/team/zorc/page/meets--events/winter-meet">Winter Meet</a>
<a href="/team/zorc/page/meets--events/spring-meet?x=1#top">Spring Meet</a>
<a href="/team/zorc/page/meets--events/spring-meet">Spring Meet again</a>
<a href="/team/zorc/page/meets--events/winter-meet/sub/page">deeper</a>
<a href="/team/other/page/meets--events/their-meet">other club</a>
<a href="https://example.com/team/zorc/page/meets--events/elsewhere">other site</a>
HTML;

$meetPage = <<<'HTML'
<a href="/zorc/UserFiles/File/Meets/26_27/3_Winter/winter-2026-friday-pm-cover_019505.pdf">Friday PM</a>
<a href="/zorc/UserFiles/File/Meets/26_27/3_Winter/psych-sheet_053544.PDF">Psych</a>
<a href="/zorc/UserFiles/File/Meets/26_27/3_Winter/deck-map_007200.png">map</a>
<a href="https://other.example/file.pdf">elsewhere</a>
<a href="https://live.example/26Winter/index.htm">Live Results</a>
HTML;

return [
    '大会の一覧から、同じクラブの大会ページだけを拾う' => static function () use ($list): void {
        $pages = HostMeetPages::meetPageLinks($list, 'https://www.gomotionapp.com/team/zorc/page/meets--events/2026-27-meet-schedule');

        Assert::same([
            'https://www.gomotionapp.com/team/zorc/page/meets--events/winter-meet',
            'https://www.gomotionapp.com/team/zorc/page/meets--events/spring-meet',
        ], $pages, '一覧ページ自身・深い階層・ほかのクラブ・ほかのサイトは外し、重複はまとめる');
    },
    '大会ページから、同じサイトの PDF だけを拾う' => static function () use ($meetPage): void {
        $pdfs = HostMeetPages::pdfLinks($meetPage, 'https://www.gomotionapp.com/team/zorc/page/meets--events/winter-meet');

        Assert::same([
            'https://www.gomotionapp.com/zorc/UserFiles/File/Meets/26_27/3_Winter/winter-2026-friday-pm-cover_019505.pdf',
            'https://www.gomotionapp.com/zorc/UserFiles/File/Meets/26_27/3_Winter/psych-sheet_053544.PDF',
        ], $pdfs);
    },
    '大会ページの名前' => static function (): void {
        Assert::same('winter-meet', HostMeetPages::label('https://www.gomotionapp.com/team/zorc/page/meets--events/winter-meet'));
    },
    '組分け表の 1 行（レーン・名前・年齢・チーム・申告タイム）' => static function (): void {
        $row = HyTekMeetProgramParser::swimmerRow('7    Jane Ann Doe              9   Whitby Swimming-ON    1:46.87');

        Assert::same(7, $row['lane']);
        Assert::same('Jane Ann', $row['first'], '名前は「名 姓」の順。最後の語を姓にする');
        Assert::same('Doe', $row['last']);
        Assert::same(9, $row['age']);
        Assert::same('Whitby Swimming-ON', $row['team'], 'チーム名に空白があってもよい');
        Assert::same(10687, $row['seed']['time_cs']);
        Assert::same(null, HyTekMeetProgramParser::swimmerRow('7    Marzipano'), '名前の語だけの行は行にしない');
    },
    '時刻の無い組は、表の並びで前後の時刻から按分する' => static function (): void {
        $times = HyTekMeetProgramParser::fillTimes([
            ['key' => '11|timed', 'heat' => 1, 'at' => '2026-12-11 16:25:00', 'date' => '2026-12-11'],
            ['key' => '11|timed', 'heat' => 2, 'at' => null, 'date' => '2026-12-11'],
            ['key' => '11|timed', 'heat' => 3, 'at' => null, 'date' => '2026-12-11'],
            ['key' => '13|timed', 'heat' => 1, 'at' => '2026-12-11 16:34:00', 'date' => '2026-12-11'],
            ['key' => '15|timed', 'heat' => 1, 'at' => null, 'date' => '2026-12-11'],
        ]);

        Assert::same('2026-12-11 16:28:00', $times['11|timed|2']);
        Assert::same('2026-12-11 16:31:00', $times['11|timed|3'], '種目の最後の組も、次の種目の時刻までで按分する');
        Assert::false(isset($times['15|timed|1']), '後ろに時刻が無ければ分からないままにする');
    },
    '組分け表の予定時刻からカードの状態を決める' => static function (): void {
        $before = RacePlanRepository::officialPlan('2026-12-11 16:43:00', '2026-12-11 16:00:00', '2026-12-11');
        Assert::same('upcoming', $before['status']);
        Assert::same(43, $before['minutes']);
        Assert::same('16:43', $before['time']);
        Assert::true($before['official']);
        Assert::true($before['is_today']);

        Assert::same('running', RacePlanRepository::officialPlan('2026-12-11 16:43:00', '2026-12-11 16:50:00', '2026-12-11')['status']);
        Assert::same('done', RacePlanRepository::officialPlan('2026-12-11 16:43:00', '2026-12-11 17:20:00', '2026-12-11')['status']);
        Assert::false(RacePlanRepository::officialPlan('2026-12-12 14:37:00', '2026-12-11 16:00:00', '2026-12-11')['is_today']);
    },
    '大会ページから、別の置き場の速報へのリンクを拾う' => static function () use ($meetPage): void {
        Assert::same(
            ['https://live.example/26Winter/index.htm'],
            HostMeetPages::liveResultLinks($meetPage, 'https://www.gomotionapp.com/team/zorc/page/meets--events/winter-meet')
        );
    },
    '速報を読むのは、大会の期間中と終わった翌日まで' => static function (): void {
        $file = tempnam(sys_get_temp_dir(), 'hostpages');
        file_put_contents($file, json_encode(['meets' => [
            'https://a.example/team/zorc/page/x/winter' => [
                'status' => 'unchanged', 'meet_start' => '2026-12-11', 'meet_end' => '2026-12-13', 'meet_id' => 42,
                'live' => ['https://live.example/26Winter/index.htm', 'https://results.example/26Winter/evtindex.htm'],
            ],
            'https://a.example/team/zorc/page/x/other' => [
                'status' => 'no_club', 'meet_start' => '2026-12-11', 'meet_end' => '2026-12-13',
                'live' => ['https://live.example/26Other/index.htm'],
            ],
        ]]));

        try {
            $expected = [['base' => 'https://live.example/', 'folder' => '26Winter', 'page' => 'https://a.example/team/zorc/page/x/winter', 'meet_id' => 42]];
            Assert::same($expected, HostMeetPages::liveFolders($file, '2026-12-11', ['results.example']));
            Assert::same($expected, HostMeetPages::liveFolders($file, '2026-12-14', ['results.example']));
            Assert::same([], HostMeetPages::liveFolders($file, '2026-12-15', ['results.example']), '終わって 2 日目からは読まない');
            Assert::same([], HostMeetPages::liveFolders($file, '2026-12-10', ['results.example']), '始まる前は読まない');
        } finally {
            unlink($file);
        }
    },
    '日付つきの大会名も、同じ大会として扱う' => static function (): void {
        Assert::true(MeetImport::namesMatch('Winter Meet', 'Winter Meet Dec 11 -13, 2026'));
        Assert::true(MeetImport::namesMatch('Zorro Winter Meet - 2026', 'Zorro Winter Meet'));
        Assert::false(MeetImport::namesMatch('Winter Meet', 'Winter Meeting'), '語の途中で切れるものは別の大会');
        Assert::false(MeetImport::namesMatch('Meet', 'Meet Two'), '短すぎる名前では決めない');
        Assert::false(MeetImport::namesMatch('Spring Meet', 'Winter Meet'));
    },
];
