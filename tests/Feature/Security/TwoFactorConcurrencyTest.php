<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\Access\TwoFactorService;
use App\Support\Security\Totp;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Real MySQL/MariaDB, a second connection (ADR-0022 §1): one authenticator code or recovery
 * code submitted by two sign-ins at the same moment is accepted once; the second waits for the
 * row lock and then finds the code used.
 */
class TwoFactorConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.mysql_second' => config('database.connections.'.config('database.default'))]);
    }

    protected function tearDown(): void
    {
        if (DB::connection('mysql_second')->transactionLevel() > 0) {
            DB::connection('mysql_second')->rollBack();
        }
        DB::purge('mysql_second');
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    public function test_one_code_used_by_two_sign_ins_at_once_works_once(): void
    {
        $user = User::factory()->create();
        $secret = Totp::newSecret();
        $codes = app(TwoFactorService::class)->confirm($user, $secret, Totp::code($secret, Totp::step()));
        $this->assertNotNull($codes);
        DB::table('users')->where('id', $user->id)->update(['two_factor_last_step' => null]);
        $code = Totp::code($secret, Totp::step());

        // The other sign-in holds the row while it accepts the same code.
        $other = DB::connection('mysql_second');
        $other->beginTransaction();
        $other->table('users')->where('id', $user->id)->lockForUpdate()->first();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            app(TwoFactorService::class)->verifyChallenge($user, $code);
            $this->fail('Expected to wait for the other sign-in');
        } catch (QueryException $e) {
            $this->assertSame(1205, (int) ($e->errorInfo[1] ?? 0));
        } finally {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }
        $other->table('users')->where('id', $user->id)->update(['two_factor_last_step' => Totp::step()]);
        $other->commit();

        $this->assertFalse(app(TwoFactorService::class)->verifyChallenge($user, $code));

        // Recovery codes too: used once, then refused.
        $this->assertTrue(app(TwoFactorService::class)->verifyChallenge($user, $codes[0]));
        $this->assertFalse(app(TwoFactorService::class)->verifyChallenge($user, $codes[0]));
    }
}
