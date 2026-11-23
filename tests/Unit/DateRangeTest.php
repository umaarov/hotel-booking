<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Hotel\DateRange;
use PHPUnit\Framework\TestCase;

class DateRangeTest extends TestCase
{
    private function nov(int $checkIn, int $checkOut): DateRange
    {
        return DateRange::between(sprintf('2026-11-%02d', $checkIn), sprintf('2026-11-%02d', $checkOut));
    }

    public function test_check_out_must_be_after_check_in(): void
    {
        $this->assertTrue($this->nov(12, 14)->isValid());
        $this->assertFalse($this->nov(15, 15)->isValid());
        $this->assertFalse($this->nov(15, 14)->isValid());
    }

    public function test_stays_that_share_a_night_overlap(): void
    {
        // Maya 12-14 and Omar 13-15 both need the night of the 13th.
        $this->assertTrue($this->nov(12, 14)->overlaps($this->nov(13, 15)));
        $this->assertTrue($this->nov(13, 15)->overlaps($this->nov(12, 14)));
    }

    public function test_the_check_out_day_is_free(): void
    {
        // Maya 12-14 and Nora 14-16 share no night.
        $this->assertFalse($this->nov(12, 14)->overlaps($this->nov(14, 16)));
        $this->assertFalse($this->nov(14, 16)->overlaps($this->nov(12, 14)));
    }
}
