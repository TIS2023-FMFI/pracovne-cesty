<?php

namespace Tests\Feature\Forms;

use App\Enums\ReceiptKind;
use App\Models\BusinessTrip;
use App\Models\InvitationLink;
use App\Models\SppSymbol;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\DatabaseTestCase;

/**
 * What a refused submission tells the person and where it sends them, for the forms whose validation lives in
 * Form Requests: the message texts, the redirect back to the form and the order of the checks.
 */
class FormRefusalOutcomesTest extends DatabaseTestCase
{
    private const FORM_PAGE = '/the-form';

    public function test_a_refused_registration_names_each_field_and_returns_to_the_form(): void
    {
        $link = InvitationLink::factory()->pending()->create();

        $response = $this->from(self::FORM_PAGE)->post(route('user.register-submit'), [
            'token' => $link->token, 'password' => 'abc', 'password_confirmation' => 'z',
            'user_types' => 'x', 'first_name' => str_repeat('a', 60),
        ]);

        $response->assertRedirect(self::FORM_PAGE);
        $response->assertSessionHasErrors([
            'first_name' => 'Pole meno môže mať maximálne 50 znakov.',
            'last_name' => 'Pole priezvisko je povinné.',
            'username' => 'Pole prihlasovacie meno je povinné.',
            'password' => 'Pole heslo musí obsahovať aspoň 8 znakov.',
            'user_types' => 'označený user types je neplatný.',
        ]);
        $this->assertContains('Potvrdenie heslo sa nezhoduje.', session('errors')->get('password'));
    }

    public function test_a_registration_with_a_wrong_token_is_forbidden_before_its_fields_are_judged(): void
    {
        $this->from(self::FORM_PAGE)->post(route('user.register-submit'), ['token' => 'nope'])
            ->assertForbidden()
            ->assertViewIs('users.invitation-invalid');
    }

    public function test_an_already_registered_email_is_the_only_complaint_even_when_fields_are_wrong(): void
    {
        $link = InvitationLink::factory()->pending()->create();
        User::factory()->extern()->create(['email' => $link->email]);

        $response = $this->from(self::FORM_PAGE)->post(route('user.register-submit'), ['token' => $link->token]);

        $response->assertRedirect(self::FORM_PAGE);
        $response->assertSessionHasErrors(['email' => 'Pole e-mail už bolo zaregistrované.']);
        $this->assertSame(['email'], array_keys(session('errors')->getBag('default')->messages()));
    }

    public function test_a_refused_login_names_the_fields_and_returns_to_the_form(): void
    {
        $response = $this->from(self::FORM_PAGE)->post(route('user.login'), []);

        $response->assertRedirect(self::FORM_PAGE);
        $response->assertSessionHasErrors([
            'username' => 'Pole používateľské meno je povinné.',
            'password' => 'Pole heslo je povinné.',
        ]);
    }

    public function test_a_refused_password_reset_request_names_the_field(): void
    {
        $response = $this->from(self::FORM_PAGE)->post(route('password.email'), []);

        $response->assertRedirect(self::FORM_PAGE);
        $response->assertSessionHasErrors(['email' => 'Pole e-mailová adresa je povinné.']);
    }

    public function test_a_refused_new_password_names_the_fields(): void
    {
        $response = $this->from(self::FORM_PAGE)->post(route('password.update'), ['password' => 'a']);

        $response->assertRedirect(self::FORM_PAGE);
        $response->assertSessionHasErrors([
            'token' => 'Pole token je povinné.',
            'email' => 'Pole e-mailová adresa je povinné.',
            'password' => 'Heslo musí mať aspoň 8 znakov.',
        ]);
    }

    public function test_a_refused_new_spp_symbol_names_the_fields_and_a_missing_grantee(): void
    {
        $response = $this->actingAs(User::factory()->secretariat()->create())->from(self::FORM_PAGE)
            ->post(route('spp.store'), ['grantee' => 99999, 'spp_symbol' => str_repeat('a', 40)]);

        $response->assertRedirect(self::FORM_PAGE);
        $response->assertSessionHasErrors([
            'spp_symbol' => 'Pole symbol ŠPP môže mať maximálne 30 znakov.',
            'functional_region' => 'Pole funkčná oblasť je povinné.',
            'financial_centre' => 'Pole finančné centrum je povinné.',
            'grantee' => 'Vybrané pole príjemca neexistuje.',
            'agency' => 'Pole Agentúra je povinné.',
            'acronym' => 'Pole Akronym projektu je povinné.',
        ]);
    }

    public function test_a_refused_spp_symbol_update_keeps_the_stock_message_for_a_missing_grantee(): void
    {
        $symbol = SppSymbol::factory()->active()->create();

        $response = $this->actingAs(User::factory()->secretariat()->create())->from(self::FORM_PAGE)
            ->put(route('spp.update', $symbol->id), ['grantee' => 99999, 'spp_symbol' => str_repeat('a', 40)]);

        $response->assertRedirect(self::FORM_PAGE);
        $response->assertSessionHasErrors([
            'spp_symbol' => 'Pole symbol ŠPP môže mať maximálne 30 znakov.',
            'grantee' => 'označený príjemca je neplatný.',
            'acronym' => 'Pole Akronym projektu je povinné.',
        ]);
    }

    public function test_a_refused_receipt_upload_says_what_is_wrong_as_json(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();

        $this->actingAs($trip->user)->postJson(route('trip.receipts.store', $trip), ['kind' => 'nonsense'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.kind.0', 'Doklady možno priložiť len k cestovnému, ubytovaniu, vložnému, poisteniu, iným nákladom a k faktúre k vložnému.')
            ->assertJsonPath('errors.files.0', 'Vyberte súbor s dokladom.');
    }

    public function test_a_refused_receipt_upload_names_the_limit_of_receipts_per_kind(): void
    {
        $trip = BusinessTrip::factory()->confirmed()->create();
        $files = array_map(fn (int $n) => UploadedFile::fake()->create("d$n.pdf", 5), range(1, 11));

        $this->actingAs($trip->user)
            ->postJson(route('trip.receipts.store', $trip), ['kind' => ReceiptKind::OTHER->value, 'files' => $files])
            ->assertUnprocessable()
            ->assertJsonPath('errors.files.0', 'K jednému druhu nákladov možno mať najviac 10 dokladov.');
    }
}
