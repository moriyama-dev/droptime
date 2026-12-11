<?php

declare(strict_types=1);

namespace DropTime\Parser\HyTek;

use DateTimeImmutable;
use DropTime\Domain\Course;
use DropTime\Parser\ParsedEntry;
use DropTime\Parser\ParsedEvent;
use DropTime\Parser\ParsedMeet;
use DropTime\Parser\ParsedSwimmer;
use DropTime\Parser\ParseResult;
use DropTime\Parser\ParserInterface;

/**
 * Hy-Tek MEET MANAGER の Meet Program（組分け表・ヒートシート）。
 *
 * 主催クラブが大会の前に PDF で公開する（例: クラブのサイトの大会ページ）。2 段組みなので、
 * Import\PdfColumnText で「見出しの帯 → 左の段 → 右の段」に並べ直したテキストを受け取る。
 *
 * 読むもの:
 *   "Zorro Aquatic Club        HY-TEK's MEET MANAGER 8.0 - 8:56 PM 2026-12-06   Page 1"  主催（ライセンス）
 *   "   Sample Winter Meet Dec 11 -13, 2026 - 2026-12-11 to 2026-12-13"                 大会名と会期
 *   "  Meet Program - Friday Afternoon December 11,2026 - GIRLS + BOYS EAST END"          このページのセッションの日付
 *   "Event 11      Girls 11 & Under 100 SC Meter IM"                                     種目
 *   "Heat   7 of 10     Finals    Starts at 04:43 PM"                                    組と開始予定時刻
 *   "Heat      2 Finals (#13 Girls 11 & Under 400 SC Meter Freestyle)"                   ページをまたいだ組（時刻なし）
 *   "  7    Jane Doe                  9   ZORC                  1:46.87"                  レーン・名前・年齢・チーム・申告タイム
 *
 * 名前は「名 姓」の順（カンマなし）。最後の語を姓とする。
 * 時刻の無い組（ページをまたいで続く組）は、表の並びで前後にある時刻つきの組から按分して補う。
 * リレーは個人に紐付かないので読まない（Psych Sheet と同じ扱い）。
 * 印字が重なって名前の語だけが 1 行に出た行（レーン番号と 1 語だけ）は、次の行（レーン番号なし・
 * 名前・年齢・チーム・タイム）を、そのレーンの行として読む。
 */
final class HyTekMeetProgramParser implements ParserInterface
{
    private ParseResult $result;

    /** @var array<string, ParsedEvent> */
    private array $events = [];

    /** @var array<string, list<array{heat: int, lane: int, at: ?string, swimmer: ParsedSwimmer, seed: array{time_cs: ?int, is_nt: bool}, team: string}>> */
    private array $rows = [];

    /** @var array<string, array<string, mixed>> 種目番号 → 種目ヘッダー */
    private array $headers = [];

    private ?string $currentEvent = null;
    private ?int $currentHeat = null;
    private ?string $currentHeatAt = null;
    private ?string $currentRound = null;
    private bool $currentIsRelay = false;
    private ?string $sessionDate = null;
    private ?string $meetName = null;
    private ?string $meetStart = null;
    private ?string $meetEnd = null;
    private ?string $host = null;

    /** 取得側（Fetch\HostMeetPages）が PDF ごとに置く区切りの行。 */
    public const FILE_MARKER = 'DropTime file:';

    /** 直前の行が "Heat <名前の語>"（割れた組の見出しの前半）だったか。 */
    private bool $heatWord = false;

    /** 折り返した組の見出しの前半。 */
    private ?string $heatCarry = null;

    /** @var list<array{key: string, heat: int, at: ?string, date: ?string}> 組の並び（表に出た順）。時刻の按分に使う */
    private array $heatOrder = [];

    /** 名前の語だけが出たレーン（次の行で本体を受ける）。 */
    private ?int $pendingLane = null;

    public function name(): string
    {
        return 'hytek-meet-program';
    }

    public function label(): string
    {
        return 'Hy-Tek MEET MANAGER 組分け表（Meet Program）';
    }

    public function confidence(string $text): int
    {
        $head = substr($text, 0, 30000);
        $program = preg_match('/^\s*Meet Program\b/m', $head) === 1;
        $heat = preg_match('/^\s*Heat\s+\d+\s+of\s+\d+\s+\S+\s+Starts at\s+\d{1,2}:\d{2}\s*[AP]M/mi', $head) === 1;

        return $program && $heat ? 90 : 0;
    }

    public function parse(string $text): ParseResult
    {
        $this->result = new ParseResult($this->name());
        $this->events = [];
        $this->rows = [];
        $this->headers = [];
        $this->currentEvent = null;
        $this->currentHeat = null;
        $this->currentHeatAt = null;
        $this->currentRound = null;
        $this->currentIsRelay = false;
        $this->sessionDate = null;
        $this->meetName = null;
        $this->meetStart = null;
        $this->meetEnd = null;
        $this->host = null;
        $this->pendingLane = null;
        $this->heatCarry = null;
        $this->heatWord = false;
        $this->heatOrder = [];

        $normalized = str_replace(["\r\n", "\r", "\f"], ["\n", "\n", "\n"], $text);
        $number = 0;

        foreach (explode("\n", $normalized) as $line) {
            $number++;
            $this->consume($number, $line);
        }

        $this->build();

        return $this->result;
    }

    private function consume(int $number, string $line): void
    {
        $trimmed = trim($line);

        if ($trimmed === '') {
            return;
        }

        // 取得側が PDF ごとに置く区切り。次の PDF の表紙を前の種目の続きとして読まないよう、状態を戻す。
        if (str_starts_with($trimmed, self::FILE_MARKER)) {
            $this->currentEvent = null;
            $this->currentHeat = null;
            $this->currentHeatAt = null;
            $this->currentIsRelay = false;
            $this->pendingLane = null;
            $this->heatCarry = null;
            $this->heatWord = false;
            $this->note($number, 'PDF の区切り');

            return;
        }

        // 長い名前が組の見出しに重なると、"Heat Rodriguez-Elizalde" と "11 of 14 Finals Starts at 12:52 PM" に割れる。
        if ($this->heatWord && preg_match('/^\d+\s+of\s+\d+\s+(Finals|Prelims)\b/i', $trimmed) === 1) {
            $trimmed = 'Heat ' . $trimmed;
        }

        $this->heatWord = preg_match('/^Heat\s+[^\d\s]\S*$/', $trimmed) === 1;

        if ($this->heatWord) {
            $this->note($number, '組の見出し（割れた前半）');

            return;
        }

        // ── 見出しの帯 ─────────────────────────────────────
        if (preg_match('/^(?<who>\S.*?)\s{2,}HY-TEK\'s MEET MANAGER\b/i', $trimmed, $m) === 1) {
            $this->host ??= trim($m['who']);
            $this->note($number, '見出し（主催）');

            return;
        }

        if (preg_match('/^(?<name>\S.*?)\s+-\s+(?<d1>\d{4}-\d{2}-\d{2})\s+to\s+(?<d2>\d{4}-\d{2}-\d{2})$/', $trimmed, $m) === 1) {
            $this->meetName ??= self::cleanMeetName($m['name']);
            $this->meetStart ??= $m['d1'];
            $this->meetEnd ??= $m['d2'];
            $this->note($number, '見出し（大会名）');

            return;
        }

        if (preg_match('/^Meet Program\s+-\s+(?<rest>.*)$/i', $trimmed, $m) === 1) {
            $date = self::dateIn($m['rest']);

            if ($date !== null) {
                $this->sessionDate = $date;
            }

            $this->note($number, '見出し（セッション）');

            return;
        }

        // ── 種目 ───────────────────────────────────────────
        // 2 種目を交互に泳ぐ組（"Event 9 / 10  Mixed / Mixed 12&O 800 Free / 1500 Free"、
        // "Heat 2 (Heat 1 Mixed 1500 Free) Starts at ..."）は読まない。下の選手を直前の種目に混ぜないよう種目を閉じる。
        if (preg_match('/^Event\s+\d+[A-Z]?\s*\/\s*\d+/', $trimmed) === 1 || preg_match('/^Heat\s+\d+\s+\(Heat\b/i', $trimmed) === 1) {
            $this->currentEvent = null;
            $this->currentHeat = null;
            $this->pendingLane = null;
            $this->result->addUnrecognized($number, $line);
            $this->note($number, '交互に泳ぐ組（読まない）');

            return;
        }

        $header = HyTekLine::eventHeader($trimmed);

        if ($header !== null) {
            $this->openEvent($header);
            $this->note($number, '種目');

            return;
        }

        // 続きページの種目: "Event 11 ...(Girls 11 & Under 100 SC Meter IM)"
        if (preg_match('/^Event\s+(?<num>\d+[A-Z]?)\s+\.\.\.\((?<rest>.*)\)$/', $trimmed, $m) === 1) {
            $header = HyTekLine::eventHeader('Event ' . $m['num'] . ' ' . $m['rest']);

            if ($header !== null) {
                $this->openEvent($header);
                $this->note($number, '種目（続き）');

                return;
            }
        }

        if (preg_match('/^Lane\s+(Name|Team)\b/i', $trimmed) === 1) {
            $this->note($number, '列見出し');

            return;
        }

        // ── 組 ─────────────────────────────────────────────
        // 2 行に折り返した組の見出し: "Heat 5 Finals (#28 Boys 12 & Over 100 SC Meter" + "Backstroke)"
        if ($this->heatCarry !== null) {
            $trimmed = $this->heatCarry . ' ' . $trimmed;
            $this->heatCarry = null;
        }

        if (preg_match('/^Heat\s+(?<heat>\d+)(?:\s+of\s+\d+)?\s+(?<round>Finals|Prelims)\b(?<rest>.*)$/i', $trimmed, $m) === 1) {
            $rest = $m['rest'];

            if (str_contains($rest, '(#') && !str_contains($rest, ')')) {
                $this->heatCarry = $trimmed;
                $this->note($number, '組（見出しの続きを待つ）');

                return;
            }

            // ページをまたいだ組は種目を括弧に書く: "Heat 2 Finals (#13 Girls 11 & Under 400 SC Meter Freestyle)"
            if (preg_match('/\(#(?<num>\d+[A-Z]?)\s+(?<title>[^)]*)\)/', $rest, $e) === 1) {
                $header = HyTekLine::eventHeader('Event ' . $e['num'] . ' ' . trim($e['title']));

                if ($header !== null) {
                    $this->openEvent($header);
                }
            }

            $time = preg_match('/Starts at\s+(?<time>\d{1,2}:\d{2}\s*[AP]M)/i', $rest, $t) === 1 ? $t['time'] : null;
            $this->openHeat((int) $m['heat'], $m['round'], $time);
            $this->note($number, $time === null ? '組（時刻なし）' : '組（開始予定）');

            return;
        }

        if ($this->currentEvent === null || $this->currentHeat === null) {
            $this->note($number, '表紙など');

            return;
        }

        if ($this->currentIsRelay) {
            $this->note($number, 'リレー（読まない）');

            return;
        }

        // ── レーン ─────────────────────────────────────────
        if (preg_match('/^(?<lane>\d{1,2})$/', $trimmed, $m) === 1) {
            $this->pendingLane = null;
            $this->note($number, '空きレーン');

            return;
        }

        $row = self::swimmerRow($trimmed);

        if ($row !== null && $row['lane'] !== null) {
            $this->pendingLane = null;
            $this->addRow($row['lane'], $row);
            $this->note($number, 'エントリー（組分け表）');

            return;
        }

        if ($row !== null && $row['lane'] === null && $this->pendingLane !== null) {
            $this->addRow($this->pendingLane, $row);
            $this->pendingLane = null;
            $this->note($number, 'エントリー（組分け表・重なった印字の次の行）');

            return;
        }

        if (preg_match('/^(?<lane>\d{1,2})\s+(?<word>[^\d\s]\S*)$/u', $trimmed, $m) === 1) {
            $this->pendingLane = (int) $m['lane'];
            $this->note($number, '名前の語だけ（次の行を待つ）');

            return;
        }

        $this->result->addUnrecognized($number, $line);
        $this->note($number, '未認識');
    }

    /** @param array<string, mixed> $header */
    private function openEvent(array $header): void
    {
        $this->currentEvent = (string) $header['number'];
        $this->currentIsRelay = (bool) $header['is_relay'];
        $this->headers[$this->currentEvent] ??= $header;
        $this->currentHeat = null;
        $this->currentHeatAt = null;
        $this->pendingLane = null;
    }

    private function openHeat(int $heat, string $round, ?string $time): void
    {
        $this->currentHeat = $heat;
        $this->currentRound = strtolower($round) === 'prelims' ? 'prelim' : 'timed';
        $this->currentHeatAt = $time !== null && $this->sessionDate !== null ? self::wallClock($this->sessionDate, $time) : null;
        $this->pendingLane = null;

        if (!$this->currentIsRelay && $this->currentEvent !== null) {
            $this->heatOrder[] = [
                'key' => $this->currentEvent . '|' . $this->currentRound,
                'heat' => $heat,
                'at' => $this->currentHeatAt,
                'date' => $this->sessionDate,
            ];
        }
    }

    /**
     * "  7    Jane Doe                  9   ZORC                  1:46.87"（レーンなしの行も受ける）
     *
     * @return array{lane: ?int, first: string, last: string, age: int, gender: ?string, team: string, seed: array{time_cs: ?int, is_nt: bool}}|null
     */
    public static function swimmerRow(string $trimmed): ?array
    {
        if (preg_match(
            '/^(?:(?<lane>\d{1,2})\s+)?(?<name>[^\d\s][^\d]*?)\s+(?<sex>[WM])?(?<age>\d{1,3})\s+(?<team>\S.*?)\s{2,}(?<seed>NT|[XxJj]{0,2}\d[\d:.]*)$/u',
            $trimmed,
            $m
        ) !== 1) {
            return null;
        }

        $seed = HyTekLine::seedToken($m['seed']);

        if ($seed === null) {
            return null;
        }

        $parts = preg_split('/\s+/u', trim($m['name'])) ?: [];

        if ($parts === []) {
            return null;
        }

        // 名前が 1 語だけの選手もいる。その語を姓として持つ。
        $last = (string) array_pop($parts);

        return [
            'lane' => ($m['lane'] ?? '') === '' ? null : (int) $m['lane'],
            'first' => implode(' ', $parts),
            'last' => $last,
            'age' => (int) $m['age'],
            'gender' => match ($m['sex'] ?? '') {
                'W' => 'F',
                'M' => 'M',
                default => null,
            },
            'team' => trim($m['team']),
            'seed' => $seed,
        ];
    }

    /** @param array<string, mixed> $row */
    private function addRow(int $lane, array $row): void
    {
        $header = $this->headers[(string) $this->currentEvent];
        $gender = $row['gender'] ?? ($header['gender'] === 'X' ? null : $header['gender']);
        $key = $this->currentEvent . '|' . $this->currentRound;

        $this->rows[$key][] = [
            'heat' => (int) $this->currentHeat,
            'lane' => $lane,
            'at' => $this->currentHeatAt,
            'swimmer' => new ParsedSwimmer($row['last'], $row['first'], null, $row['age'], $gender, $row['team'], null),
            'seed' => $row['seed'],
            'team' => $row['team'],
        ];
    }

    private function build(): void
    {
        $votes = [];
        $filled = self::fillTimes($this->heatOrder);

        foreach ($this->rows as $key => $rows) {
            [$number, $round] = explode('|', $key);
            $header = $this->headers[$number];
            $votes[] = $header['course']->value;
            $numeric = ctype_digit($number) ? (int) $number : 0;
            $event = new ParsedEvent(
                $number,
                $round,
                $header['gender'],
                $header['distance'],
                $header['stroke'],
                $header['course'],
                $header['age_group'],
                false,
                null,
                $numeric * 10 + ($round === 'prelim' ? 1 : 3),
            );

            $lanes = [];

            foreach ($rows as $row) {
                // 反対側のプールで泳ぐ組は、両方の組分け表に同じものが載る。同じ組・同じレーンは 1 件にする。
                $lane = $row['heat'] . '|' . $row['lane'];

                if (isset($lanes[$lane])) {
                    if ($lanes[$lane] !== $row['swimmer']->normalizedKey()) {
                        $this->result->addWarning(sprintf(
                            '種目 %s の %d 組 %d レーンに、組分け表どうしで違う選手が載っています（先に読んだほうを使いました）。',
                            $number,
                            $row['heat'],
                            $row['lane']
                        ));
                    }

                    continue;
                }

                $lanes[$lane] = $row['swimmer']->normalizedKey();
                $event->addEntry(new ParsedEntry(
                    $row['swimmer'],
                    $row['heat'],
                    $row['lane'],
                    $row['seed']['time_cs'],
                    $row['seed']['is_nt'],
                    $row['team'],
                    null,
                    $filled[$key . '|' . $row['heat']] ?? $row['at'],
                ));
            }

            $this->events[$key] = $event;
        }

        uasort($this->events, static fn (ParsedEvent $a, ParsedEvent $b): int => $a->sortOrder <=> $b->sortOrder);

        foreach ($this->events as $event) {
            $this->result->addEvent($event);
        }

        if ($this->meetName === null || $this->meetStart === null) {
            $this->result->addWarning('大会名と日付を見出しから読み取れませんでした。投入前に手で補ってください。');
        }

        if ($votes === []) {
            return;
        }

        $counts = array_count_values($votes);
        arsort($counts);
        $course = Course::tryFrom((string) array_key_first($counts)) ?? Course::SCM;

        $this->result->setMeet(new ParsedMeet(
            $this->meetName ?? '',
            $this->meetStart ?? '',
            $course,
            $this->meetEnd,
            $this->host,
            null,
        ));
    }

    /**
     * 組ごとの開始予定時刻。書かれていない組（ページをまたいで続く組など）は、表に出た順で
     * 前後にある時刻つきの組（同じ日）の時刻から、間にある組の数で按分する。前後のどちらかが無ければ分からないままにする。
     *
     * @param list<array{key: string, heat: int, at: ?string, date: ?string}> $order
     * @return array<string, string> "種目|round|組" → 'Y-m-d H:i:s'
     */
    public static function fillTimes(array $order): array
    {
        $times = [];
        $count = count($order);

        // 印字された時刻を先に決める（同じ組が 2 つの表に載り、片方にだけ時刻があることがある）。
        foreach ($order as $item) {
            if ($item['at'] !== null) {
                $times[$item['key'] . '|' . $item['heat']] ??= $item['at'];
            }
        }

        foreach ($order as $i => $item) {
            $id = $item['key'] . '|' . $item['heat'];

            if ($item['at'] !== null || isset($times[$id])) {
                continue;
            }

            $before = null;
            $after = null;

            for ($j = $i - 1; $j >= 0; $j--) {
                if ($order[$j]['at'] !== null) {
                    $before = $j;

                    break;
                }
            }

            for ($j = $i + 1; $j < $count; $j++) {
                if ($order[$j]['at'] !== null) {
                    $after = $j;

                    break;
                }
            }

            if ($before === null || $after === null
                || substr((string) $order[$before]['at'], 0, 10) !== substr((string) $order[$after]['at'], 0, 10)) {
                continue;
            }

            $t0 = strtotime((string) $order[$before]['at']);
            $t1 = strtotime((string) $order[$after]['at']);

            if ($t0 === false || $t1 === false || $t1 < $t0) {
                continue;
            }

            $ratio = ($i - $before) / ($after - $before);
            $times[$id] ??= date('Y-m-d H:i:00', (int) round($t0 + ($t1 - $t0) * $ratio));
        }

        return $times;
    }

    /** "Sample Winter Meet Dec 11 -13, 2026" → "Sample Winter Meet"（名前の後ろに付いた会期を落とす） */
    private static function cleanMeetName(string $name): string
    {
        $clean = preg_replace(
            '/\s+(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Sept|Oct|Nov|Dec)[a-z]*\.?\s+\d{1,2}\b.*$/i',
            '',
            trim($name)
        );

        return trim($clean === null || $clean === '' ? $name : $clean);
    }

    /** "Friday Afternoon December 11,2026 - GIRLS ..." → "2026-12-11" */
    private static function dateIn(string $text): ?string
    {
        if (preg_match(
            '/\b(?<month>January|February|March|April|May|June|July|August|September|October|November|December)\s+(?<day>\d{1,2}),\s*(?<year>\d{4})\b/i',
            $text,
            $m
        ) !== 1) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!F j Y', ucfirst(strtolower($m['month'])) . ' ' . $m['day'] . ' ' . $m['year']);

        return $date === false ? null : $date->format('Y-m-d');
    }

    /** ("2026-12-11", "04:43 PM") → "2026-12-11 16:43:00" */
    private static function wallClock(string $date, string $time): ?string
    {
        $at = DateTimeImmutable::createFromFormat('!Y-m-d g:i A', $date . ' ' . strtoupper(preg_replace('/\s+/', ' ', trim($time)) ?? $time));

        if ($at === false) {
            $at = DateTimeImmutable::createFromFormat('!Y-m-d g:iA', $date . ' ' . strtoupper(str_replace(' ', '', $time)));
        }

        return $at === false ? null : $at->format('Y-m-d H:i:s');
    }

    private function note(int $number, string $kind): void
    {
        $this->result->noteLine($number, $kind);
    }
}
