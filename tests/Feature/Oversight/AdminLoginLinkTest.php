<?php

namespace Tests\Feature\Oversight;

use App\Http\Controllers\Web\AdminPasswordController;
use App\Mail\AdminLoginLink;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\TestCase;

class AdminLoginLinkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutMiddleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function adminUser(): User
    {
        return User::create(['name' => 'Ada Admin', 'email' => 'ada@example.test', 'password' => 'old-password-1']);
    }

    /** Runs the command and returns [exit code, everything it printed]. */
    private function runCommand(array $args): array
    {
        $code = Artisan::call('flock:admin-login-link', $args);

        return [$code, Artisan::output()];
    }

    private function sentMail(): AdminLoginLink
    {
        $sent = null;
        Mail::assertSent(AdminLoginLink::class, function (AdminLoginLink $mail) use (&$sent) {
            $sent = $mail;

            return true;
        });

        return $sent;
    }

    public function test_the_link_sets_the_password(): void
    {
        $user = $this->adminUser();
        $url = AdminPasswordController::linkFor($user);

        $this->get($url)->assertOk()->assertSee('ada@example.test')->assertSee('Set your Flock admin password');

        $this->post($url, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post($url, ['password' => 'a-good-one-42', 'password_confirmation' => 'nope-nope-42'])->assertSessionHasErrors('password');

        $this->post($url, ['password' => 'a-good-one-42', 'password_confirmation' => 'a-good-one-42'])
            ->assertOk()->assertSee('Password set')->assertSee('/admin/login');

        $this->assertTrue(Hash::check('a-good-one-42', $user->fresh()->password));
        $this->assertTrue(Activity::where('log_name', 'oversight')
            ->where('description', 'Admin set their password from a login link')
            ->where('subject_id', $user->id)->exists());
    }

    public function test_a_used_link_is_refused(): void
    {
        $user = $this->adminUser();
        $url = AdminPasswordController::linkFor($user);

        $this->post($url, ['password' => 'a-good-one-42', 'password_confirmation' => 'a-good-one-42'])->assertOk();

        $this->get($url)->assertForbidden();
        $this->post($url, ['password' => 'another-one-42', 'password_confirmation' => 'another-one-42'])->assertForbidden();
        $this->assertTrue(Hash::check('a-good-one-42', $user->fresh()->password));
    }

    public function test_expired_unsigned_and_tampered_links_are_refused(): void
    {
        $user = $this->adminUser();
        $other = User::create(['name' => 'Other', 'email' => 'other@example.test', 'password' => 'whatever-123']);

        // Unsigned.
        $this->get(route('admin.password.edit', ['user' => $user->id, 'v' => AdminPasswordController::fingerprint($user)]))
            ->assertForbidden();

        // Pointed at someone else.
        $url = AdminPasswordController::linkFor($user);
        $this->get(str_replace('admin-password/'.$user->id, 'admin-password/'.$other->id, $url))->assertForbidden();

        // Expired.
        Carbon::setTestNow(now()->addMinutes(AdminPasswordController::LINK_MINUTES + 1));
        $this->get($url)->assertForbidden();
        $this->post($url, ['password' => 'a-good-one-42', 'password_confirmation' => 'a-good-one-42'])->assertForbidden();
        $this->assertTrue(Hash::check('old-password-1', $user->fresh()->password));
    }

    public function test_a_leader_link_does_not_open_the_admin_page(): void
    {
        // Same id, different kind of link: the fingerprints differ.
        $user = $this->adminUser();
        $url = AdminPasswordController::linkFor($user);
        $leaderStyle = preg_replace('/v=[^&]+/', 'v='.substr(hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key')), 0, 20), $url);

        $this->get($leaderStyle)->assertForbidden();
    }

    public function test_command_emails_an_existing_admin_without_touching_their_password(): void
    {
        $user = $this->adminUser();
        $hash = $user->fresh()->password;

        [$code, $output] = $this->runCommand(['email' => 'ADA@example.test']);

        $this->assertSame(0, $code);
        $this->assertSame('Login link emailed to ada@example.test', trim($output));
        $this->assertSame($hash, $user->fresh()->password);
        $this->assertSame(1, User::count());

        $mail = $this->sentMail();
        $body = $mail->render();
        $this->assertTrue($mail->hasTo('ada@example.test'));
        $this->assertStringContainsString('signature=', $mail->url);
        $this->assertStringContainsString($mail->url, $body);
        $this->assertStringNotContainsString('old-password-1', $body);
        $this->assertStringNotContainsString('password:', strtolower($body));
        $this->assertStringNotContainsString($mail->url, $output);
        $this->assertStringNotContainsString('signature', $output);
        $this->assertStringNotContainsString('http', $output);

        $this->assertTrue(Activity::where('log_name', 'oversight')->where('description', 'Admin login link emailed')
            ->where('subject_id', $user->id)->exists());
    }

    public function test_command_creates_the_admin_with_create_then_emails_a_working_link(): void
    {
        [$code, $output] = $this->runCommand(['email' => 'new@example.test', '--create' => true, '--name' => 'New Person']);

        $this->assertSame(0, $code);
        $this->assertSame("Created admin login for new@example.test\nLogin link emailed to new@example.test", trim($output));

        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertSame('New Person', $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->scope_group_id);
        $this->assertNull($user->oversight_role);
        $this->assertFalse((bool) $user->is_super_admin);
        $this->assertNotEmpty($user->password);

        $mail = $this->sentMail();
        $this->assertTrue($mail->hasTo('new@example.test'));
        $this->assertStringNotContainsString($mail->url, $output);
        $this->assertStringNotContainsString('http', $output);

        // The emailed link works and sets the password.
        $this->post($mail->url, ['password' => 'a-good-one-42', 'password_confirmation' => 'a-good-one-42'])->assertOk();
        $this->assertTrue(Hash::check('a-good-one-42', $user->fresh()->password));

        $this->assertTrue(Activity::where('log_name', 'oversight')->where('description', 'Admin login created by flock:admin-login-link')
            ->where('subject_id', $user->id)->exists());
    }

    public function test_create_defaults_the_name_and_leaves_an_existing_admin_alone(): void
    {
        $this->runCommand(['email' => 'pat@example.test', '--create' => true]);
        $this->assertSame('pat', User::where('email', 'pat@example.test')->value('name'));

        $user = $this->adminUser();
        $user->forceFill(['oversight_role' => User::OVERSIGHT])->save();
        $hash = $user->fresh()->password;

        [$code, $output] = $this->runCommand(['email' => 'ada@example.test', '--create' => true, '--name' => 'Renamed']);

        $this->assertSame(0, $code);
        $this->assertSame('Login link emailed to ada@example.test', trim($output));
        $this->assertSame('Ada Admin', $user->fresh()->name);
        $this->assertSame($hash, $user->fresh()->password);
        $this->assertSame(User::OVERSIGHT, $user->fresh()->oversight_role, 'oversight_role stays with flock:oversight');
    }

    public function test_command_without_create_refuses_an_unknown_email(): void
    {
        [$code, $output] = $this->runCommand(['email' => 'nobody@example.test']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('--create', $output);
        $this->assertSame(0, User::count());
        Mail::assertNothingSent();
    }

    public function test_command_refuses_a_bad_email(): void
    {
        [$code] = $this->runCommand(['email' => 'not-an-email', '--create' => true]);

        $this->assertSame(1, $code);
        $this->assertSame(0, User::count());
        Mail::assertNothingSent();
    }
}
