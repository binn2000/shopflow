<?php

namespace App\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * An inclusive range of local calendar days (ADR-022). Queries use the half-open UTC range
 * [startUtc, endExclusiveUtc) so timestamps on the boundary days are counted exactly once.
 */
final class ReportPeriod
{
    private function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    public static function timezone(): string
    {
        return (string) config('reports.timezone');
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone())->startOfDay();
    }

    /**
     * Reads ?from=Y-m-d&to=Y-m-d (both inclusive, local days). Defaults to today.
     *
     * @throws ValidationException
     */
    public static function fromRequest(Request $request): self
    {
        $data = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $tz = self::timezone();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'], $tz)->startOfDay() : self::today();
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'], $tz)->startOfDay() : self::today();

        $max = (int) config('reports.max_period_days');
        if ((int) $from->diffInDays($to) + 1 > $max) {
            throw ValidationException::withMessages(['to' => "A report can cover at most {$max} days."]);
        }

        return new self($from, $to);
    }

    /** A period from two local days, both inclusive (callers have already validated the range). */
    public static function between(CarbonImmutable $from, CarbonImmutable $to): self
    {
        return new self($from->startOfDay(), $to->startOfDay());
    }

    /** The period of the last $days days ending today (inclusive). */
    public static function lastDays(int $days): self
    {
        $to = self::today();

        return new self($to->subDays($days - 1), $to);
    }

    public function startUtc(): CarbonImmutable
    {
        return $this->from->utc();
    }

    public function endExclusiveUtc(): CarbonImmutable
    {
        return $this->to->addDay()->utc();
    }

    /** @return list<string> every local day in the period, Y-m-d */
    public function days(): array
    {
        $days = [];
        for ($d = $this->from; $d <= $this->to; $d = $d->addDay()) {
            $days[] = $d->toDateString();
        }

        return $days;
    }

    /** @return array{from: string, to: string, days: int, timezone: string} */
    public function toArray(): array
    {
        return [
            'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(),
            'days' => count($this->days()),
            'timezone' => self::timezone(),
        ];
    }
}
