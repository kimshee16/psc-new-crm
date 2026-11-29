<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use OTPHP\InternalClock;
use OTPHP\TOTP;
use Tests\TestCase;

class CrmMfaTest extends TestCase
{
    use RefreshDatabase;

    public function test_enrolment_requires_an_authenticator_and_subsequent_sign_ins_reject_replayed_codes(): void
    {
        config(['auth.require_mfa' => true]);
        $this->freezeTime();
        $user = User::factory()->create(['account_type' => 'Counsellor']);
        $credentials = ['email' => $user->email, 'password' => 'password', 'remember' => '1'];

        $this->get('/clients')->assertRedirect('/login');
        $this->post('/login', $credentials)->assertRedirect('/login/verify');
        $this->assertGuest();
        $this->get('/clients')->assertRedirect('/login');
        $secret = Crypt::decryptString(session('pending_mfa.secret'));
        $this->get('/login/verify')->assertOk()->assertSee($secret);
        $totp = TOTP::createFromSecret($secret, new InternalClock());
        $code = $totp->at(now()->timestamp);
        $this->from('/login/verify')->post('/login/verify', ['code' => 'invalid'])->assertSessionHasErrors('code');
        $this->post('/login/verify', ['code' => $code])->assertRedirect('/clients');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($secret, $user->fresh()->getRawOriginal('mfa_secret'));
        $this->get('/configuration')->assertForbidden();

        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', $credentials)->assertRedirect('/login/verify');
        $this->get('/login/verify')->assertOk()->assertDontSee($secret);
        $this->from('/login/verify')->post('/login/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->travel(30)->seconds();
        $this->post('/login/verify', ['code' => $totp->at(now()->timestamp)])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_replace_legacy_enrollment_and_opt_in_from_account_security(): void
    {
        config(['auth.require_mfa' => false]);
        $this->freezeTime();
        $legacy = TOTP::generate(new InternalClock(), 20)->getSecret();
        $user = User::factory()->create();
        $user->forceFill(['mfa_secret' => $legacy, 'mfa_last_step' => intdiv(now()->timestamp, 30)])->save();
        $credentials = ['email' => $user->email, 'password' => 'password'];

        $this->get('/account/security')->assertRedirect('/login');
        $this->post('/login', $credentials)->assertRedirect('/account/security');
        $this->get('/account/security')->assertOk()->assertSee('data:image/svg+xml;base64,')->assertDontSee($legacy);
        $secret = Crypt::decryptString(session('mfa_enrollment.secret'));
        $code = TOTP::createFromSecret($secret, new InternalClock())->at(now()->timestamp);
        $this->from('/account/security')->post('/account/security', ['password' => 'wrong', 'code' => $code])
            ->assertSessionHasErrors('password');
        $this->assertSame($legacy, $user->fresh()->mfa_secret);
        $this->post('/account/security', ['password' => 'password', 'code' => $code])->assertRedirect('/account/security');
        $this->assertSame($secret, $user->fresh()->mfa_secret);
        $this->assertTrue($user->fresh()->mfa_opted_in);
        $this->get('/account/security')->assertOk()->assertDontSee($secret)->assertSee('Two-step verification is enabled.');

        $this->post('/logout');
        $this->post('/login', $credentials)->assertRedirect('/login/verify');
        $this->get('/login/verify')->assertOk()->assertDontSee('data:image/svg+xml;base64,')->assertDontSee($secret);
        $this->from('/login/verify')->post('/login/verify', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_existing_sessions_and_expired_or_revoked_challenges_require_a_fresh_password(): void
    {
        config(['auth.require_mfa' => true]);
        $user = User::factory()->create();
        $credentials = ['email' => $user->email, 'password' => 'password'];
        $this->actingAs($user)->getJson('/clients')->assertUnauthorized();
        $this->post('/login', $credentials)->assertRedirect('/login/verify');
        $this->travel(5)->minutes();
        $this->get('/login/verify')->assertRedirect('/login');
        $this->post('/login', $credentials)->assertRedirect('/login/verify');
        $user->update(['password' => 'ChangedPassword123!']);
        $this->post('/login/verify', ['code' => '123456'])->assertRedirect('/login');
        $this->assertGuest();
    }
}
