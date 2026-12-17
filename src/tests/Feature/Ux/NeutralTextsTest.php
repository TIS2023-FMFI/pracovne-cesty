<?php

namespace Tests\Feature\Ux;

use App\Enums\TripState;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\DatabaseTestCase;

/**
 * The texts do not assume who holds a post (Peter, 13. 12.): the secretariat instead of "pani sekretárka" or
 * "administrátor", no "prihlásená/ný", and the polite "Vás" with a capital letter.
 */
class NeutralTextsTest extends DatabaseTestCase
{
    public function test_logging_in_and_out_is_announced_without_a_gender(): void
    {
        $user = User::factory()->extern()->create(['password' => Hash::make('local-secret')]);

        $this->post(route('user.login'), ['username' => $user->username, 'password' => 'local-secret'])
            ->assertSessionHas('message', 'Prihlásenie prebehlo úspešne.');
        $this->post(route('user.logout'))
            ->assertSessionHas('message', 'Odhlásenie prebehlo úspešne.');
    }

    public function test_the_header_shows_the_name_and_the_secretariat_badge(): void
    {
        $secretariat = User::factory()->secretariat()->create(['first_name' => 'Lucia', 'last_name' => 'Bartošová']);

        $this->actingAs($secretariat)->get(route('homepage'))
            ->assertSee('Lucia Bartošová')
            ->assertSee('Sekretariát')
            ->assertDontSee('Prihlásený ako')
            ->assertDontSee('Administrátor');
    }

    public function test_no_state_description_speaks_of_an_administrator(): void
    {
        foreach (TripState::cases() as $state) {
            $this->assertStringNotContainsStringIgnoringCase('administrátor', $state->description(), $state->name);
        }
        $this->assertStringContainsString('sekretariát ju ešte nepotvrdil', TripState::NEW->description());
    }

    public function test_a_note_is_confirmed_without_naming_who_reads_it(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($trip->user)->put(route('trip.add-comment', $trip), ['note' => 'Doklad donesiem.'])
            ->assertSessionHas('message', 'Poznámka bola pridaná.');
    }

    public function test_the_confirmation_mail_reads_as_agreed(): void
    {
        Mail::fake();
        $trip = BusinessTrip::factory()->create(['place' => 'Viedeň']);

        $this->actingAs(User::factory()->secretariat()->create())->put(route('trip.confirm', $trip), ['sofia_id' => '2026/0500']);

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo($trip->user->email)
            && str_starts_with($mail->messageText, 'chceme Vás informovať, že Vaša pracovná cesta s ID 2026/0500')
            && str_ends_with($mail->messageText, "s miestom konania Viedeň bola spracovaná a bol jej pridelený identifikátor.\n"
                .'Prosíme Vás, aby ste sa dostavili na podpísanie cestovného príkazu.'));
    }

    public function test_the_accounting_mail_reads_as_agreed(): void
    {
        Mail::fake();
        $trip = BusinessTrip::factory()->completed()->create(['place' => 'Žilina']);

        $this->actingAs(User::factory()->secretariat()->create())->put(route('trip.close', $trip));

        Mail::assertSent(SimpleMail::class, fn (SimpleMail $mail) => $mail->hasTo($trip->user->email)
            && str_ends_with($mail->messageText, "s miestom konania Žilina bola vyúčtovaná.\n"
                .'Prosíme Vás, aby ste sa so všetkými potrebnými dokladmi dostavili na podpísanie vyúčtovania pracovnej cesty.'));
    }

    public function test_the_mails_greet_with_good_day(): void
    {
        foreach (glob(resource_path('views/emails/*_user*.blade.php')) as $template) {
            $text = file_get_contents($template);
            $this->assertStringNotContainsString('Vážený používateľ', $text, basename($template));
        }
        $this->assertStringContainsString('Dobrý deň,', file_get_contents(resource_path('views/emails/sign_request_user.blade.php')));
    }
}
