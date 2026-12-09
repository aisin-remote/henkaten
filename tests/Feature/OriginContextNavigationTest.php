<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Line;
use App\Models\Origin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OriginContextNavigationTest extends TestCase
{
    use RefreshDatabase;

    /** @dataProvider initialCookies */
    public function test_browser_selected_origin_survives_employee_detail_edit_and_return_to_master(bool $encrypted): void
    {
        $dc = Origin::create(['name' => 'DC']);
        $ma = Origin::create(['name' => 'MA ASSY']);
        $this->actingAs($this->user([$dc->id, $ma->id]));
        $employee = $this->employee($ma);
        foreach ([$dc, $ma] as $origin) {
            Line::create(['name' => $origin->id === $ma->id ? 'MA001' : 'DCAA01', 'origin_id' => $origin->id,
                'status_man' => 'running', 'status_method' => 'running', 'status_machine' => 'running',
                'status_material' => 'running', 'photo' => 'AS1.png', 'total_emp' => 1]);
        }

        // Cover both Portal JavaScript and an older HttpOnly cookie from a WA link.
        if ($encrypted) {
            $this->withCookie('origin', $dc->id);
        } else {
            $this->withUnencryptedCookie('origin', $ma->id);
        }
        foreach ([route('employee.index', $ma->id), route('detailEmployee', $employee),
            route('editEmployee', $employee), route('employee.index')] as $url) {
            $response = $this->get($url)->assertOk();
            $this->assertOrigin($response, $ma);
            $response->assertSeeText('MA001')->assertDontSeeText('DCAA01');
            $response->assertSee('href="/employee/planning/'.$ma->id.'"', false);
            $response->assertSee('href="/dashboard/'.$ma->id.'"', false);
            $response->assertCookie('origin', $ma->id);
            $this->withUnencryptedCookie('origin', $response->getCookie('origin', false)->getValue());
        }
        $this->assertSame($ma->id, $employee->fresh()->origin_id);

        $response = $this->get(route('employee.index', $dc->id))->assertOk();
        $this->assertOrigin($response, $dc);
        $response->assertCookie('origin', $dc->id);
        $this->withUnencryptedCookie('origin', $response->getCookie('origin', false)->getValue());
        $this->assertOrigin($this->get(route('employee.index'))->assertOk(), $dc);
    }

    public static function initialCookies(): array
    {
        return ['browser plain cookie' => [false], 'previous encrypted cookie' => [true]];
    }

    /** @dataProvider rejectedCookies */
    public function test_cookie_cannot_select_unassigned_inactive_or_invalid_origins(string $kind): void
    {
        $own = Origin::create(['name' => 'DC']);
        $other = Origin::create(['name' => 'OTHER', 'is_active' => $kind !== 'inactive']);
        $assigned = $kind === 'inactive' ? [$own->id, $other->id] : [$own->id];
        $this->actingAs($this->user($assigned));
        $employee = $this->employee($own);
        $cookie = $kind === 'invalid' ? 'invalid-origin' : $other->id;

        $response = $this->withCookie('origin', $cookie)
            ->get(route('detailEmployee', $employee))->assertOk();
        $this->assertOrigin($response, $own);
        $response->assertDontSee('data-origin-id="'.$other->id.'"', false);
    }

    public static function rejectedCookies(): array
    {
        return [['unassigned'], ['inactive'], ['invalid']];
    }

    private function assertOrigin(TestResponse $response, Origin $origin): void
    {
        preg_match('/<body[^>]*data-active-origin="([^"]+)"/', $response->getContent(), $matches);
        $this->assertSame($origin->id, $matches[1] ?? null);
        $response->assertSee('data-header-origin title="'.$origin->name.'"', false);
    }

    private function user(array $origins): User
    {
        return User::create(['name' => 'Petugas', 'npk' => '123456', 'role' => 'MGR',
            'password' => bcrypt('test'), 'origin_id' => json_encode($origins)]);
    }

    private function employee(Origin $origin): Employee
    {
        return Employee::create(['name' => 'Operator Contoh', 'npk' => '654321', 'role' => 'Operator',
            'origin_id' => $origin->id, 'photo' => '', 'status' => 'active']);
    }
}
