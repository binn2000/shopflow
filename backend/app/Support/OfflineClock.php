<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Judges the till's clock against the server's when an offline sale arrives (ADR-035).
 *
 * The till sends its clock at the moment of syncing, so the difference measures the clock alone, not how long the
 * sale waited. The sale keeps the till's time (that is when the customer paid), never a time in the future. How far
 * the clocks differ decides what is recorded: under 5 minutes nothing; 5 min – 1 h the skew is stored; 1 – 24 h a light
 * warning flag; over 24 h a flag and the order needs a manager's review.
 */
final class OfflineClock
{
    public const NORMAL_SECONDS = 300;

    public const NOTICE_SECONDS = 3600;

    public const REVIEW_SECONDS = 86400;

    /**
     * @return array{at: CarbonImmutable, skew: int, flags: list<string>, review: bool}
     *                                                                                  at = time the sale is booked at; skew = received − till clock at sync (negative: till ahead)
     */
    public static function assess(CarbonImmutable $soldAt, CarbonImmutable $sentAt, CarbonImmutable $received): array
    {
        $skew = $received->getTimestamp() - $sentAt->getTimestamp();
        $size = abs($skew);

        $flags = [];
        // A sale dated in the future also gives away a till that was ahead when it sold, even if corrected since.
        if ($skew < -self::NORMAL_SECONDS || $soldAt->getTimestamp() - $received->getTimestamp() > self::NORMAL_SECONDS) {
            $flags[] = 'clock_ahead';
        }
        if ($size > self::REVIEW_SECONDS) {
            $flags[] = 'clock_skew_major';
        } elseif ($size > self::NOTICE_SECONDS) {
            $flags[] = 'clock_skew_minor';
        }

        return [
            'at' => $soldAt->greaterThan($received) ? $received : $soldAt,
            'skew' => $skew,
            'flags' => $flags,
            'review' => $size > self::REVIEW_SECONDS,
        ];
    }
}
