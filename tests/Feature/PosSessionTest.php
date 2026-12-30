<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PosSessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['session.driver' => 'database', 'session.lifetime' => 120, 'session.lottery' => [0, 100]]);
    }

    public function test_heartbeats_keep_a_database_session_alive_beyond_its_original_lifetime(): void
    {
        [$id, $user] = $this->cashierSession();

        for ($i = 0; $i < 3; $i++) {
            $this->travel(110)->minutes();
            $response = $this->heartbeat($id)->assertOk()
                ->assertJsonPath('user_id', $user->id)
                ->assertJsonPath('token', 'cashier-token');

            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertDatabaseHas('sessions', ['id' => $id, 'last_activity' => now()->timestamp]);
        }
    }

    public function test_a_session_that_really_expired_requires_login_and_cannot_be_revived_by_a_heartbeat(): void
    {
        [$id] = $this->cashierSession();
        $this->travel(121)->minutes();

        $this->heartbeat($id)->assertUnauthorized();
    }

    public function test_logout_invalidates_the_session_even_when_the_pos_is_open(): void
    {
        [$id] = $this->cashierSession();
        $this->heartbeat($id)->assertOk();
        $this->post(route('logout'))->assertRedirect();

        $this->heartbeat($id)->assertUnauthorized();
    }

    public function test_pos_script_renders_a_heartbeat_interval_shorter_than_the_session_lifetime(): void
    {
        foreach ([120 => 60000, 1 => 20000] as $lifetime => $interval) {
            config(['session.lifetime' => $lifetime]);
            $script = view('medcare.menu.penjualan.pos.jsMain', [
                'transactionTypes' => [],
                'paymentMethods' => [],
                'canSwitchPosBranch' => false,
                'posBranches' => collect(),
                'selectedPosBranchId' => null,
            ])->render();

            $this->assertStringContainsString('const posSessionInterval = '.$interval.';', $script);
        }
    }

    private function cashierSession(): array
    {
        $user = User::factory()->create();
        $id = Str::random(40);
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'payload' => base64_encode(serialize([
                Auth::guard('web')->getName() => $user->id,
                '_token' => 'cashier-token',
            ])),
            'last_activity' => now()->timestamp,
        ]);

        return [$id, $user];
    }

    private function heartbeat(string $id): TestResponse
    {
        // Each simulated request must read the database rather than reuse the
        // previous request's in-memory session or authenticated guard.
        Auth::forgetGuards();
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');

        return $this->withCookie(config('session.cookie'), $id)->withCredentials()
            ->getJson(route('session.csrf-token'));
    }
}
