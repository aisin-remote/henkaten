<?php

namespace Tests\Unit;

use App\Services\LineStatusService;
use Tests\TestCase;

class LineStatusServiceTest extends TestCase
{
    public function test_stop_has_priority_over_henkaten(): void
    {
        $this->assertSame('stop', LineStatusService::resolve(['henkaten', 'stop']));
    }

    public function test_unsolved_henkaten_is_preserved(): void
    {
        $this->assertSame('henkaten', LineStatusService::resolve(['henkaten']));
    }

    public function test_fallback_is_used_when_every_problem_is_solved(): void
    {
        $this->assertSame('running', LineStatusService::resolve([]));
        $this->assertSame('henkaten', LineStatusService::resolve([], 'henkaten'));
    }
}
