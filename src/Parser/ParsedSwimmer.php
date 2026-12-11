<?php

declare(strict_types=1);

namespace DropTime\Parser;

use DropTime\Support\Str;

/**
 * パース結果の中の選手。DB の swimmers に落とす前の状態。
 * 生年が書かれず年齢だけのことがあるため、両方を持てるようにしてある。
 */
final class ParsedSwimmer
{
    public function __construct(
        public readonly string $lastName,
        public readonly string $firstName,
        public readonly ?int $birthYear = null,
        public readonly ?int $age = null,
        public readonly ?string $gender = null,
        public readonly ?string $teamCode = null,
        public readonly ?string $teamName = null,
        /** 名が先でコンマの無い名前（"Zomudaz Van Dese"）から、最後の語を姓として読んだ。姓と名の境目は推測。 */
        public readonly bool $givenNameFirst = false,
    ) {
    }

    /**
     * 名が先の名前で、姓と名の境目を変えた読み方の候補（今の読み方を先頭に）。
     * "A B C" なら 姓 C・名 A B → 姓 B C・名 A の順。名が先でなければ自分だけ。
     *
     * @return list<self>
     */
    public function nameSplits(): array
    {
        if (!$this->givenNameFirst) {
            return [$this];
        }

        $words = explode(' ', Str::collapseSpaces($this->firstName . ' ' . $this->lastName));
        $splits = [$this];

        for ($lastWords = 2; $lastWords < count($words); $lastWords++) {
            $splits[] = new self(
                implode(' ', array_slice($words, -$lastWords)),
                implode(' ', array_slice($words, 0, count($words) - $lastWords)),
                $this->birthYear,
                $this->age,
                $this->gender,
                $this->teamCode,
                $this->teamName,
                true,
            );
        }

        return $splits;
    }

    public function fullName(): string
    {
        return Str::collapseSpaces($this->firstName . ' ' . $this->lastName);
    }

    /** 突き合わせキー。照合順序に依存しない比較のために使う。 */
    public function normalizedKey(): string
    {
        return Str::swimmerKey($this->lastName, $this->firstName);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'last_name' => $this->lastName,
            'first_name' => $this->firstName,
            'birth_year' => $this->birthYear,
            'age' => $this->age,
            'gender' => $this->gender,
            'team_code' => $this->teamCode,
            'team_name' => $this->teamName,
            'normalized_key' => $this->normalizedKey(),
        ];
    }
}
