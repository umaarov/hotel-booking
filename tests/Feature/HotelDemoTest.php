<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class HotelDemoTest extends TestCase
{
    public function test_the_demo_prints_the_nine_expected_lines(): void
    {
        $expected = <<<'TXT'
Free rooms 12-14 Nov: R7, R8
Maya books R7 12-14 Nov: Accepted R101
Omar books R7 13-15 Nov: Unavailable
Nora books R7 14-16 Nov: Accepted R102
Omar books R8 15-15 Nov: InvalidDates
Free rooms 12-14 Nov: R8
Maya cancels R101: True
Free rooms 12-14 Nov: R7, R8
Confirmation emails sent: 2
TXT;

        $this->assertSame(0, Artisan::call('hotel:demo'));
        $this->assertSame($expected, trim(Artisan::output()));
    }

    public function test_the_race_demo_gives_the_room_to_one_guest_only(): void
    {
        $expected = <<<'TXT'
Maya and Omar both book R7 for 12-14 Nov at the same moment...
Maya: Accepted R101
Omar: Unavailable
Confirmed reservations for R7 on 12-14 Nov: 1
Only one guest has R7.
TXT;

        $this->assertSame(0, Artisan::call('hotel:demo', ['--race' => true]));
        $this->assertSame($expected, trim(Artisan::output()));
    }
}
