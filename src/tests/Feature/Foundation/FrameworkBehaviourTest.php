<?php

namespace Tests\Feature\Foundation;

use App\Models\InvitationLink;
use App\Models\PritomnostUser;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\DatabaseTestCase;

/**
 * Behaviour the framework decides and an upgrade of Laravel could change without any failing feature (2D.1).
 */
class FrameworkBehaviourTest extends DatabaseTestCase
{
    /** Cost Pritomnost hashes its passwords with; differs from the cost of this application. */
    private const PRITOMNOST_BCRYPT_COST = 10;

    public function test_validation_errors_and_the_typed_input_survive_the_redirect_back(): void
    {
        $link = InvitationLink::factory()->pending()->create();

        $page = $this->from(route('user.register', ['token' => $link->token]))
            ->followingRedirects()
            ->post(route('user.register-submit'), [
                'token' => $link->token,
                'first_name' => 'Jana',
                'last_name' => 'Novakova',
                'username' => 'jana.novakova',
                'password' => 'short',
                'password_confirmation' => 'short',
            ]);

        $page->assertOk();
        $page->assertSee('value="jana.novakova"', false);
        $page->assertSee('is-invalid', false);
    }

    public function test_a_pritomnost_user_logs_in_again_and_pritomnost_keeps_its_password(): void
    {
        $hashFromPritomnost = password_hash('shared-secret', PASSWORD_BCRYPT, ['cost' => self::PRITOMNOST_BCRYPT_COST]);
        $pritomnostUser = PritomnostUser::factory()->create(['password' => $hashFromPritomnost]);
        $credentials = ['username' => $pritomnostUser->username, 'password' => 'shared-secret'];

        $this->post(route('user.login'), $credentials);
        $this->assertAuthenticated();
        Auth::logout();
        $this->post(route('user.login'), $credentials);

        $this->assertAuthenticatedAs(User::where('personal_id', $pritomnostUser->personal_id)->sole());
        $this->assertSame($hashFromPritomnost, $pritomnostUser->fresh()->password);
    }

    public static function smtpSettings(): array
    {
        return [
            'STARTTLS on the submission port' => [587, null, false],
            'plain relay on port 25' => [25, null, false],
            'implicit TLS on port 465' => [465, null, true],
            'implicit TLS chosen on another port' => [2465, 'smtps', true],
        ];
    }

    #[DataProvider('smtpSettings')]
    public function test_the_smtp_connection_is_built_from_the_mail_settings(int $port, ?string $scheme, bool $implicitTls): void
    {
        config(['mail.mailers.smtp' => array_merge(config('mail.mailers.smtp'), [
            'host' => 'smtp.example.org', 'port' => $port, 'scheme' => $scheme,
        ])]);
        Mail::purge('smtp');

        $transport = Mail::mailer('smtp')->getSymfonyTransport();

        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertSame(
            ['smtp.example.org', $port, $implicitTls],
            [$transport->getStream()->getHost(), $transport->getStream()->getPort(), $transport->getStream()->isTLS()]
        );
    }

    public function test_attachments_stay_in_the_same_folder(): void
    {
        $this->assertSame(storage_path('app/receipts/1.pdf'), Storage::disk('local')->path('receipts/1.pdf'));
    }
}
