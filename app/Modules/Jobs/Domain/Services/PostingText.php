<?php

declare(strict_types=1);

namespace App\Modules\Jobs\Domain\Services;

/** Removes what re-publishing sites glue onto postings. */
final class PostingText
{
    private const string REPOST_MARK = '/\s*#J-\d+-Ljbffr\b/i';

    private const string AMOUNT = '(?:[$€£]\s?\d[\d.,]*\s?k?|\d[\d.,]*\s?k?\s?(?:[$€£]|(?:USD|EUR|GBP)\b)|\d{2,3}\s?k(?=\s?[-–]))';

    private const string UNIT = '(?:\s?(?:\/|per\s|por\s)?\s?(?:hr|hour|hora|day|día|month|mes|year|año|annum|yr|OTE|gross|bruto|brutos|b)\b\.?)*';

    public static function description(string $html): string
    {
        return (string) preg_replace(self::REPOST_MARK, '', $html);
    }

    /**
     * @return array{title: string, salary: ?string} the title without the salary glued to its end, and that salary
     */
    public static function title(string $title): array
    {
        $title = trim((string) preg_replace(self::REPOST_MARK, '', $title));
        $range = self::AMOUNT.'(?:\s?(?:-|–|to|a)\s?(?:'.self::AMOUNT.'|\d[\d.,]*\s?k?))?';
        $suffix = '/\s*(?:[-–—|,:]\s*|[(\[]\s*)((?:(?:up to|hasta)\s+)?'.$range.self::UNIT.')\s*[)\]]?$/iu';

        if (preg_match($suffix, $title, $match, PREG_OFFSET_CAPTURE) === 1 && $match[0][1] > 0) {
            return ['title' => substr($title, 0, $match[0][1]), 'salary' => $match[1][0]];
        }

        return ['title' => $title, 'salary' => null];
    }
}
