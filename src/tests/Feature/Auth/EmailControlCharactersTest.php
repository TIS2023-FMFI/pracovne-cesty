<?php

namespace Tests\Feature\Auth;

use App\Models\InvitationLink;
use App\Models\User;
use App\Rules\EmailAddress;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class EmailControlCharactersTest extends DatabaseTestCase
{
    public static function maliciousAddresses(): array
    {
        return [
            'CRLF with Bcc header' => ["victim@example.com\r\nBcc: attacker@example.com"],
            'line feed inside' => ["victim@example.com\nattacker@example.com"],
            'tab inside' => ["vic\ttim@example.com"],
            'NUL inside' => ["victim@exam\x00ple.com"],
        ];
    }

    #[DataProvider('maliciousAddresses')]
    public function test_invitation_ignores_an_address_with_control_characters(string $address): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->secretariat()->create());

        $this->post(route('user.invite'), ['email' => $address]);

        $this->assertSame(0, InvitationLink::count());
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    #[DataProvider('maliciousAddresses')]
    public function test_invitation_still_invites_the_clean_address_next_to_a_malicious_one(string $address): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->secretariat()->create());

        $this->post(route('user.invite'), ['email' => 'clean@example.com;'.$address]);

        $this->assertSame(['clean@example.com'], InvitationLink::pluck('email')->all());
    }

    #[DataProvider('maliciousAddresses')]
    public function test_forgotten_password_rejects_an_address_with_control_characters(string $address): void
    {
        Mail::fake();

        $response = $this->post(route('password.email'), ['email' => $address]);

        $response->assertSessionHasErrors('email');
    }

    #[DataProvider('maliciousAddresses')]
    public function test_new_password_rejects_an_address_with_control_characters(string $address): void
    {
        User::factory()->extern()->create();

        $response = $this->post(route('password.update'), [
            'token' => 'some-token',
            'email' => $address,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        $response->assertSessionHasErrors('email');
    }

    #[DataProvider('maliciousAddresses')]
    public function test_the_shared_rules_reject_an_address_with_control_characters(string $address): void
    {
        $this->assertTrue($this->validate($address)->fails());
    }

    /**
     * The built-in email rule refuses these addresses too, so the outcome alone would not show
     * that our own rule is in place.
     */
    #[DataProvider('maliciousAddresses')]
    public function test_the_explicit_control_character_rule_is_among_those_that_fail(string $address): void
    {
        $validator = $this->validate($address);
        $validator->fails();

        $this->assertArrayHasKey('NotRegex', $validator->failed()['email']);
    }

    public function test_the_shared_rules_accept_ordinary_addresses(): void
    {
        $this->assertFalse($this->validate('jana.novakova@example.com')->fails());
        $this->assertFalse($this->validate($this->addressOfLength(EmailAddress::MAX_LENGTH))->fails());
        $this->assertTrue($this->validate($this->addressOfLength(EmailAddress::MAX_LENGTH + 1))->fails());
    }

    private function validate(string $address): \Illuminate\Validation\Validator
    {
        return Validator::make(['email' => $address], ['email' => EmailAddress::rules()]);
    }

    private function addressOfLength(int $length): string
    {
        $local = str_repeat('a', 60);
        $domainTail = '.example.com';
        $label = str_repeat('b', $length - strlen($local) - 1 - strlen($domainTail));

        return $local.'@'.$label.$domainTail;
    }
}
