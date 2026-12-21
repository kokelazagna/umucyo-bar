<?php

namespace Tests\Feature\Landing;

use App\Exceptions\ImmutableRecordException;
use App\Http\Controllers\Auth\RegistrationController;
use App\Models\Plan;
use App\Models\TermsAcceptance;
use App\Notifications\ConfirmEmailCode;
use App\Support\Landing\LegalText;
use App\Support\Landing\PendingSignUp;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Feature\Admin\AdminFixtures;
use Tests\TestCase;

/** D-123: the public landing page at `/` and self sign-up with the 14-day trial. */
class LandingAndRegistrationTest extends TestCase
{
    use AdminFixtures, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Notification::fake();
        // The legal texts still have open points, so sign-up is open only where drafts are shown.
        config(['landing.enabled' => true, 'landing.registration' => true, 'landing.legal_drafts' => true]);
    }

    private function body(array $overrides = []): array
    {
        $t = $this->token();

        return array_merge(['bar_name' => 'Kimironko Corner '.$t, 'full_name' => 'Aline Uwase', 'email' => 'owner.'.$t.'@example.test',
            'phone' => '0788 000 111', 'password' => 'Secret123', 'accept_terms' => '1'], $overrides);
    }

    /** The form only: a code is sent. */
    private function form(array $body): TestResponse
    {
        return $this->nextRequest()->spa()->postJson('/api/v1/auth/register', $body);
    }

    private function confirm(string $code): TestResponse
    {
        return $this->nextRequest()->spa()->postJson('/api/v1/auth/register/confirm', ['code' => $code]);
    }

    /** The last code sent to this address. */
    private function code(string $email): string
    {
        $code = '';
        Notification::assertSentOnDemand(ConfirmEmailCode::class, function (ConfirmEmailCode $mail, array $channels, object $to) use ($email, &$code) {
            if ($to->routes['mail'] === $email) {
                $code = $mail->code;
            }

            return true;
        });

        return $code;
    }

    private function wrong(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }

    /** Both steps: the form and, when it is accepted, the code from the e-mail. */
    private function signUp(array $body): TestResponse
    {
        $answer = $this->form($body);

        return $answer->getStatusCode() === 202 ? $this->confirm($this->code($body['email'])) : $answer;
    }

    private function counts(): array
    {
        return array_map(fn (string $table) => DB::table($table)->count(),
            ['organizations', 'users', 'organization_user', 'organization_subscriptions']);
    }

    public function test_a_guest_sees_the_landing_page_and_a_member_keeps_the_dashboard(): void
    {
        $this->get('/')->assertOk()->assertSee('Run Your Hospitality Business Smarter.')->assertSee('45,000')->assertSee('750,000')
            ->assertSee(route('register'))->assertDontSee('LANDING_')
            ->assertSee('You keep selling.')->assertDontSee('Today you need a connection'); // offline works since F7

        $this->actingMember('owner');
        $this->get('/')->assertOk()->assertDontSee('Run Your Hospitality Business Smarter.')->assertViewIs('dashboard.index');
    }

    public function test_switched_off_the_home_page_asks_for_sign_in_and_sign_up_does_not_exist(): void
    {
        config(['landing.enabled' => false, 'landing.registration' => false]);
        $this->get('/')->assertRedirect('/login?return=%2F');
        $this->get('/register')->assertNotFound();
        $this->get('/login')->assertOk()->assertDontSee('Start a free trial');
        $before = $this->counts();
        $this->signUp($this->body())->assertNotFound();
        $this->assertSame($before, $this->counts());
    }

    public function test_the_page_hides_sign_up_and_the_demo_button_when_they_are_not_available(): void
    {
        config(['landing.registration' => false, 'landing.whatsapp' => '', 'landing.email' => '']);
        $this->get('/')->assertOk()->assertDontSee('Start free trial')->assertDontSee('Book a demo')->assertDontSee('Space for a photo')->assertDontSee('To add before publishing');

        config(['landing.whatsapp' => '+250 788 000 000']);
        $this->get('/')->assertOk()->assertSee('https://wa.me/250788000000?text=', false);
    }

    public function test_signing_up_creates_one_bar_with_its_owner_and_a_trial_and_signs_the_owner_in(): void
    {
        $before = $this->counts();
        $body = $this->body();
        $this->signUp($body)->assertCreated();
        $this->assertSame(array_map(fn (int $n) => $n + 1, $before), $this->counts());

        $org = DB::table('organizations')->where('name', $body['bar_name'])->first();
        $user = DB::table('users')->where('email', $body['email'])->first();
        $this->assertSame('active', $org->status);
        $this->assertSame((int) $org->id, (int) $user->organization_id);
        $this->assertTrue(password_verify($body['password'], $user->password_hash));
        $this->assertSame((int) $this->role('owner')->id, (int) DB::table('organization_user')->where('user_id', $user->id)->where('organization_id', $org->id)->value('role_id'));

        $trial = DB::table('organization_subscriptions')->where('organization_id', $org->id)->first();
        $this->assertSame('trial', $trial->status);
        $this->assertSame(now()->addDays(14)->toDateString(), substr((string) $trial->trial_ends_at, 0, 10));
        $this->assertSame('trial', DB::table('plans')->where('id', $trial->plan_id)->value('code'));

        $audit = $this->audits((int) $org->id, 'organization_create');
        $this->assertCount(1, $audit);
        $this->assertStringContainsString('self sign-up', $audit[0]);
        $this->assertStringNotContainsString($body['password'], $audit[0]);

        $this->nextRequest()->spa()->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('organization.id', $org->id);
    }

    public function test_nothing_is_created_before_the_code_and_the_code_works_once(): void
    {
        $before = $this->counts();
        $body = $this->body();
        $this->get('/register/confirm')->assertRedirect(route('register'));
        $this->form($body)->assertStatus(202)->assertJsonMissing(['code' => $this->code($body['email'])]);
        $this->assertSame($before, $this->counts());
        $this->nextRequest()->spa()->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->get('/register/confirm')->assertOk()->assertSee($body['email'])->assertDontSee($this->code($body['email']));
        $this->get('/register')->assertOk()->assertSee($body['bar_name'])->assertDontSee($body['password']);

        $session = serialize(session()->all());
        foreach ([$body['password'], $body['email'], $this->code($body['email'])] as $secret) {
            $this->assertStringNotContainsString($secret, $session);
        }

        $code = $this->code($body['email']);
        $this->confirm(substr($code, 0, 3).' '.substr($code, 3))->assertCreated();
        $this->assertSame(array_map(fn (int $n) => $n + 1, $before), $this->counts());
        auth('web')->logout();
        $this->confirm($code)->assertStatus(422);
        $this->assertSame(array_map(fn (int $n) => $n + 1, $before), $this->counts());
    }

    public function test_wrong_old_and_expired_codes_are_refused(): void
    {
        $before = $this->counts();
        $this->confirm('123456')->assertStatus(422)->assertJsonPath('errors.code.0', PendingSignUp::EXPIRED);
        $this->nextRequest()->spa()->postJson('/api/v1/auth/register/resend')->assertStatus(422);

        $body = $this->body();
        $this->form($body)->assertStatus(202);
        $first = $this->code($body['email']);
        foreach (range(1, PendingSignUp::ATTEMPTS) as $i) {
            $this->confirm($this->wrong($first))->assertStatus(422)->assertJsonPath('errors.code.0', PendingSignUp::WRONG);
        }
        $this->confirm($first)->assertStatus(422)->assertJsonPath('errors.code.0', PendingSignUp::BLOCKED);

        do { // a new code replaces the old one (a repeat of the same digits would prove nothing)
            $this->nextRequest()->spa()->postJson('/api/v1/auth/register/resend')->assertStatus(202);
        } while ($this->code($body['email']) === $first);
        $this->confirm($first)->assertStatus(422)->assertJsonPath('errors.code.0', PendingSignUp::WRONG);

        $this->travel(PendingSignUp::MINUTES)->minutes();
        $this->confirm($this->code($body['email']))->assertStatus(422)->assertJsonPath('errors.code.0', PendingSignUp::EXPIRED);
        $this->assertSame($before, $this->counts());
    }

    public function test_one_address_gets_a_limited_number_of_codes(): void
    {
        $body = $this->body();
        foreach (range(1, PendingSignUp::SENDS_PER_HOUR) as $i) {
            $this->form($body)->assertStatus(202);
        }
        $this->form($body)->assertStatus(422)->assertJsonPath('errors.email.0', PendingSignUp::TOO_MANY_SENT);
        $this->nextRequest()->spa()->postJson('/api/v1/auth/register/resend')->assertStatus(422);
        Notification::assertSentOnDemandTimes(ConfirmEmailCode::class, PendingSignUp::SENDS_PER_HOUR);
    }

    public function test_an_address_taken_while_waiting_creates_nothing(): void
    {
        $body = $this->body();
        $this->form($body)->assertStatus(202);
        $other = $this->legacyUser($this->organization(), 'cashier');
        DB::table('users')->where('id', $other->id)->update(['email' => $body['email']]);
        $before = $this->counts();
        $this->confirm($this->code($body['email']))->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->assertSame($before, $this->counts());
    }

    public function test_an_e_mail_that_cannot_be_sent_is_said_and_keeps_nothing(): void
    {
        Notification::swap(new ChannelManager($this->app));
        Mail::shouldReceive('mailer')->andThrow(new TransportException('down'));
        $this->form($this->body())->assertStatus(503)->assertJsonPath('message', 'We could not send the e-mail. Please try again in a few minutes.');
        $this->get('/register/confirm')->assertRedirect(route('register'));
    }

    public function test_the_e_mail_holds_the_code_and_no_mail_server_closes_sign_up(): void
    {
        $mail = (new ConfirmEmailCode('012345', 'Aline'))->toMail(new AnonymousNotifiable);
        $this->assertStringContainsString('012345', $mail->subject);
        $this->assertStringContainsString('012345', (string) $mail->render());

        $this->assertTrue(RegistrationController::open());
        config(['landing.legal_drafts' => false, 'landing.email' => 'hello@example.test', 'landing.whatsapp' => '250700000001', 'mail.default' => 'log']);
        $this->assertFalse(RegistrationController::open());
    }

    public function test_the_acceptance_is_recorded_once_with_the_versions_the_person_and_the_address(): void
    {
        $this->get('/register')->assertOk()->assertSee('name="accept_terms"', false)->assertSee(route('legal', 'terms'))->assertSee(route('legal', 'privacy'));
        $body = $this->body(['terms_version' => 'x', 'user_id' => 1, 'ip_address' => '9.9.9.9']);
        $this->signUp($body)->assertCreated();

        $user = DB::table('users')->where('email', $body['email'])->first();
        $rows = DB::table('terms_acceptances')->where('organization_id', $user->organization_id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame((int) $user->id, (int) $rows[0]->user_id);
        $this->assertSame(LegalText::version('terms'), $rows[0]->terms_version);
        $this->assertSame(LegalText::version('privacy'), $rows[0]->privacy_version);
        $this->assertSame('127.0.0.1', $rows[0]->ip_address);
        $this->assertNotNull($rows[0]->created_at);

        // Another bar cannot see it, and nobody can change or delete it.
        [, $other] = $this->actingMember('owner');
        $this->assertSame(0, TenantContext::current()->runFor((int) $other->id, fn () => TermsAcceptance::query()->count()));
        TenantContext::current()->runFor((int) $user->organization_id, function () {
            $row = TermsAcceptance::query()->sole();
            foreach ([fn () => $row->update(['terms_version' => str_repeat('0', 64)]), fn () => $row->delete()] as $change) {
                try {
                    $change();
                    $this->fail('An acceptance was changed.');
                } catch (ImmutableRecordException) {
                }
            }
        });
    }

    public function test_sign_up_stays_closed_online_while_a_legal_text_has_open_points(): void
    {
        config(['landing.legal_drafts' => false]);
        if (LegalText::openPoints('terms') + LegalText::openPoints('privacy') === 0) {
            config(['landing.email' => null]); // a missing contact is an open point too
        }
        $before = $this->counts();
        $this->get('/register')->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('Start free trial');
        $this->get('/login')->assertOk()->assertDontSee('Start a free trial');
        $this->signUp($this->body())->assertNotFound();
        $this->assertSame($before, $this->counts());
    }

    public function test_the_new_owner_sees_nothing_of_another_bar_and_cannot_choose_an_existing_one(): void
    {
        [, $other] = $this->actingMember('owner');
        $product = $this->newProduct($this->newCategory());
        auth('web')->logout();
        $members = DB::table('organization_user')->where('organization_id', $other->id)->count();

        $body = $this->body(['organization_id' => $other->id, 'organization' => $other->id, 'slug' => $other->slug, 'role_id' => 1, 'plan' => 'bar', 'status' => 'active']);
        $this->signUp($body)->assertCreated();

        $this->assertSame($members, DB::table('organization_user')->where('organization_id', $other->id)->count());
        $this->assertNotSame((int) $other->id, (int) DB::table('users')->where('email', $body['email'])->value('organization_id'));
        $this->api()->getJson('/api/v1/products')->assertOk()->assertJsonCount(0, 'data');
        $this->api()->getJson('/api/v1/products/'.$product['id'])->assertNotFound();
        $this->api()->getJson('/api/v1/platform/organizations')->assertUnauthorized();
    }

    public function test_two_bars_with_the_same_name_and_the_same_mailbox_name_get_their_own_codes(): void
    {
        $t = $this->token();
        $this->signUp($this->body(['bar_name' => 'Umucyo '.$t, 'email' => 'same'.$t.'@one.test']))->assertCreated();
        auth('web')->logout();
        $this->signUp($this->body(['bar_name' => 'Umucyo '.$t, 'email' => 'same'.$t.'@two.test']))->assertCreated();
        $this->assertCount(2, array_unique(DB::table('organizations')->where('name', 'Umucyo '.$t)->pluck('slug')->all()));
        $this->assertCount(2, array_unique(DB::table('users')->whereIn('email', ['same'.$t.'@one.test', 'same'.$t.'@two.test'])->pluck('username')->all()));
    }

    public function test_wrong_input_creates_nothing(): void
    {
        $taken = $this->legacyUser($this->organization(), 'cashier');
        DB::table('users')->where('id', $taken->id)->update(['email' => 'taken-'.$this->token().'@example.test']);
        $email = DB::table('users')->where('id', $taken->id)->value('email');
        $before = $this->counts();

        $this->signUp([])->assertStatus(422)->assertJsonValidationErrors(['bar_name', 'full_name', 'email', 'phone', 'password', 'accept_terms']);
        foreach ([null, '', '0', 'no', ['1']] as $refused) {
            Cache::flush();
            $this->signUp($this->body(['accept_terms' => $refused]))->assertStatus(422)->assertJsonValidationErrors(['accept_terms']);
        }
        Cache::flush();
        $this->signUp($this->body(['password' => 'short1']))->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->signUp($this->body(['email' => strtoupper($email)]))->assertStatus(422)->assertJsonValidationErrors(['email']);
        Cache::flush();
        $this->signUp($this->body(['website' => 'http://spam.test']))->assertStatus(422);
        $this->signUp($this->body(['bar_name' => ['x'], 'email' => ['y'], 'password' => ['z']]))->assertStatus(422);
        $this->assertSame($before, $this->counts());
    }

    public function test_a_retired_trial_plan_closes_sign_up(): void
    {
        Plan::query()->updateOrCreate(['code' => 'trial'], ['name' => 'Trial', 'max_users' => 5, 'max_locations' => 1, 'status' => 'retired']);
        $before = $this->counts();
        $this->signUp($this->body())->assertStatus(409)->assertJsonPath('message', RegistrationController::CLOSED);
        $this->assertSame($before, $this->counts());
    }

    public function test_sign_up_is_limited_per_address(): void
    {
        foreach (range(1, 6) as $i) {
            $this->signUp([])->assertStatus(422);
        }
        $this->signUp($this->body())->assertStatus(429);
    }
}
