<?php

namespace Tests\Feature\Language;

use App\Enums\DocumentType;
use App\Enums\Language;
use App\Enums\TripState;
use App\Jobs\DeliverMail;
use App\Mail\SimpleMail;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\Country;
use App\Models\InvitationLink;
use App\Models\IssuedDocument;
use App\Models\User;
use App\Services\DocumentArchive;
use App\ViewModels\TripFormOptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\DatabaseTestCase;

/** Which language a person gets: the account, the switch, the browser, Slovak (2B.8). */
class LanguageTest extends DatabaseTestCase
{
    public function test_a_guest_gets_the_language_of_the_browser_and_otherwise_slovak(): void
    {
        $this->assertLanguage('en', $this->homePage('en-GB,en;q=0.9'));
        $this->assertLanguage('sk', $this->homePage('de'));
        $this->assertLanguage('sk', $this->homePage('sk,en;q=0.5'));
    }

    public function test_the_switch_wins_over_the_browser(): void
    {
        $this->post(route('language', Language::ENGLISH))->assertRedirect()->assertCookie(Language::COOKIE, 'en');

        $this->assertLanguage('en', $this->withCookie(Language::COOKIE, 'en')->homePage('sk'));
        $this->assertLanguage('sk', $this->withCookie(Language::COOKIE, 'xx')->homePage('sk'));
        $this->post('/language/de')->assertNotFound();
    }

    public function test_the_switch_on_the_page_of_a_refused_request_leads_home(): void
    {
        $trip = BusinessTrip::factory()->create();

        $this->from(route('trip.confirm', $trip))->post(route('language', Language::ENGLISH))->assertRedirect(route('homepage'));
        $this->from(route('instructions'))->post(route('language', Language::ENGLISH))->assertRedirect(route('instructions'));
    }

    public function test_the_choice_of_somebody_signed_in_is_kept_in_the_account(): void
    {
        $person = User::factory()->employee()->create();

        $this->actingAs($person)->post(route('language', Language::ENGLISH));

        $this->assertSame(Language::ENGLISH, $person->fresh()->language);
        $this->assertLanguage('en', $this->withCookie(Language::COOKIE, 'sk')->homePage('sk'));
    }

    public function test_the_profile_changes_the_language_and_can_leave_it_to_the_browser(): void
    {
        $person = User::factory()->employee()->create();

        $this->saveProfile($person, 'en')->assertSessionHas('message', 'The profile was saved.');
        $this->assertSame(Language::ENGLISH, $person->fresh()->language);

        $this->saveProfile($person->fresh(), '')->assertCookieExpired(Language::COOKIE);
        $this->assertNull($person->fresh()->language);

        $this->saveProfile($person->fresh(), 'de')->assertSessionHasErrors('language');
    }

    public function test_a_mail_is_in_the_language_of_its_recipient_not_of_the_sender(): void
    {
        Queue::fake();
        $secretariat = User::factory()->secretariat()->create(['language' => Language::ENGLISH]);
        $trip = BusinessTrip::factory()->create();

        $this->actingAs($secretariat)->put(route('trip.cancel', $trip), ['cancellation_reason' => 'x']);
        $this->assertStringContainsString('bola stornovaná.', $this->mailTo($trip->user));
        $this->assertStringContainsString('Dobrý deň,', $this->mailTo($trip->user));

        $traveller = User::factory()->employee()->create(['language' => Language::ENGLISH]);
        $slovak = User::factory()->secretariat()->create();
        $another = BusinessTrip::factory()->for($traveller)->create();
        $this->actingAs($slovak)->put(route('trip.cancel', $another), ['cancellation_reason' => 'x']);
        $this->assertStringContainsString('was cancelled.', $this->mailTo($traveller));
        $this->assertStringContainsString('Hello,', $this->mailTo($traveller));
        $this->assertStringContainsString('Open the trip', $this->mailTo($traveller));
    }

    public function test_an_invitation_is_in_both_languages(): void
    {
        Mail::fake();
        $secretariat = User::factory()->secretariat()->create(['language' => Language::ENGLISH]);

        $this->actingAs($secretariat)->post(route('user.invite'), ['email' => 'guest@example.com']);

        Mail::assertSent(SimpleMail::class, static function (SimpleMail $mail) {
            $mail->assertHasSubject('Pracovné cesty - registrácia / Business trips - registration');
            foreach (['Dobrý deň,', 'Pre registráciu kliknite na tento odkaz:', 'Hello,', 'To register, click this link:'] as $text) {
                $mail->assertSeeInHtml($text);
                $mail->assertSeeInText($text);
            }

            return substr_count($mail->render(), InvitationLink::sole()->token) >= 2;
        });
    }

    public function test_a_reminder_is_in_the_language_of_the_traveller(): void
    {
        Mail::fake();
        $traveller = User::factory()->employee()->create(['language' => Language::ENGLISH]);
        BusinessTrip::factory()->for($traveller)->confirmed()->between(now()->subDays(9), now()->subDays(7))->create();

        $this->artisan('trip-reports:send-deadline-reminders');

        Mail::assertSent(SimpleMail::class, static fn (SimpleMail $mail) => $mail->locale === 'en' && str_contains($mail->messageText, 'in 3 days, '));
        $this->assertSame('sk', app()->getLocale());
    }

    public function test_the_choices_have_english_names_and_the_slovak_one_when_there_is_none(): void
    {
        Country::where('name', 'Čile')->update(['name_en' => null]);
        $traveller = User::factory()->employee()->create();

        $english = Language::ENGLISH->during(static fn () => TripFormOptions::forNewTrip($traveller));

        $this->assertContains('Austria', $english->countries);
        $this->assertContains('Čile', $english->countries);
        $this->assertContains('conference', $english->purposes);
        $this->assertContains('Rakúsko', TripFormOptions::forNewTrip($traveller)->countries);
    }

    public function test_the_secretariat_gives_an_english_name(): void
    {
        $country = Country::where('name', 'Čile')->sole();

        $this->actingAs(User::factory()->secretariat()->create())
            ->put(route('codebooks.update', ['countries', $country->id]), ['name' => 'Čile', 'name_en' => 'Republic of Chile', 'user_visible' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Republic of Chile', $country->fresh()->name_en);
    }

    public function test_an_official_document_is_the_same_whoever_makes_it(): void
    {
        Storage::fake('uploads');
        $trip = BusinessTrip::factory()->confirmed()->create(['conference_fee_id' => ConferenceFee::factory()]);
        $secretariat = User::factory()->secretariat()->create();

        $this->actingAs($secretariat)->post(route('trip.documents.issue', $trip), ['fileType' => DocumentType::CONTROL_SHEET->value]);
        $secretariat->update(['language' => Language::ENGLISH]);
        $this->actingAs($secretariat)->post(route('trip.documents.issue', $trip), ['fileType' => DocumentType::CONTROL_SHEET->value]);

        [$slovak, $english] = IssuedDocument::orderBy('id')->get()
            ->map(static fn (IssuedDocument $document) => self::textOf(app(DocumentArchive::class)->absolutePath($document)))->all();
        $this->assertSame($slovak, $english);
        $this->assertSame(1, IssuedDocument::distinct()->count('file_name'));
    }

    public function test_the_state_is_shown_in_the_language_of_the_screen(): void
    {
        $this->assertSame('Potvrdená', TripState::CONFIRMED->label());
        $this->assertSame('Confirmed', Language::ENGLISH->during(TripState::CONFIRMED->label(...)));
        $this->assertSame('sk', app()->getLocale());
    }

    private static function textOf(string $docx): string
    {
        $zip = new \ZipArchive;
        $zip->open($docx);

        return (string) $zip->getFromName('word/document.xml');
    }

    private function homePage(string $browser): TestResponse
    {
        return $this->get(route('instructions'), ['Accept-Language' => $browser]);
    }

    private function assertLanguage(string $expected, TestResponse $page): void
    {
        $page->assertOk()->assertSee('<html lang="'.$expected.'">', false);
    }

    private function saveProfile(User $person, string $language): TestResponse
    {
        return $this->actingAs($person)->put(route('profile.update'), [
            ...$person->only(['first_name', 'last_name', 'email', 'iban', 'department', 'address']), 'language' => $language,
        ]);
    }

    private function mailTo(User $recipient): string
    {
        $mail = Queue::pushed(DeliverMail::class, static fn (DeliverMail $job) => $job->mail->recipient === $recipient->email)->last()->mail;

        return $mail->render();
    }
}
