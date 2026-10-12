<?php

namespace Tests\Unit;

use App\Models\Pivot;
use PHPUnit\Framework\TestCase;

class PivotTest extends TestCase
{
    public function test_unknown_briefing_role_is_rejected_before_querying_database(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Pivot::briefingPerson('origin-id', 'unknown-role');
    }
}
