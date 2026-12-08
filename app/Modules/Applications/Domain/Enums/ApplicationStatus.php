<?php

declare(strict_types=1);

namespace App\Modules\Applications\Domain\Enums;

enum ApplicationStatus: string
{
    /** Starred from the listing. */
    case Saved = 'saved';
    /** Cover letter / tailored CV ready (quick apply). */
    case Prepared = 'prepared';
    case Applied = 'applied';
    case Interview = 'interview';
    case Offer = 'offer';
    case Accepted = 'accepted';
    /** The person turned the offer down. */
    case Declined = 'declined';
    /** The employer turned the person down. */
    case Rejected = 'rejected';
    /** The employer never answered. */
    case NoResponse = 'no_response';

    /** The board column the status belongs to. */
    public function column(): string
    {
        return match ($this) {
            self::Saved, self::Prepared => 'to_apply',
            self::Applied => 'applied',
            self::Interview => 'interview',
            self::Offer, self::Accepted => 'offer',
            self::Declined, self::Rejected, self::NoResponse => 'discarded',
        };
    }

    /**
     * The board, left to right. Dropping a card on a column gives it the first status listed.
     *
     * @return list<array{key: string, statuses: list<string>}>
     */
    public static function columns(): array
    {
        $columns = ['to_apply' => [], 'applied' => [], 'interview' => [], 'offer' => [], 'discarded' => []];
        // Rejected is what a card dropped on "discarded" most often means.
        foreach ([self::Saved, self::Prepared, self::Applied, self::Interview, self::Offer, self::Accepted, self::Rejected, self::Declined, self::NoResponse] as $status) {
            $columns[$status->column()][] = $status->value;
        }

        return array_map(fn (string $key, array $statuses): array => ['key' => $key, 'statuses' => $statuses], array_keys($columns), array_values($columns));
    }

    /** Past the point of applying: quick apply and "mark as applied" must not move these back. */
    public function isPastApplying(): bool
    {
        return ! in_array($this, [self::Saved, self::Prepared, self::Applied], true);
    }

    /** Nothing more is expected from the employer. */
    public function isClosed(): bool
    {
        return in_array($this, [self::Accepted, self::Declined, self::Rejected, self::NoResponse], true);
    }
}
