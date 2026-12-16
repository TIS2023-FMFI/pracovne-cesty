<?php

namespace Tests\Feature\Language;

use App\Enums\Language;
use App\Enums\TripState;
use App\Models\BusinessTrip;
use App\Models\Contribution;
use App\Models\Staff;
use App\Models\User;
use App\Support\BrowserTexts;
use App\Support\DocumentSettings;
use App\ViewModels\TripHistory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\DatabaseTestCase;

/** Every text of the screens and mails is written in Slovak and has its English in lang/en.json (2B.8). */
class TranslationsTest extends DatabaseTestCase
{
    private const SLOVAK_LETTER = '/[áäčďéíĺľňóôŕšťúýžÁČĎÉÍĽŇÓŠŤÚÝŽ]/u';

    private const TEXT = "'((?:\\\\.|[^'\\\\])*)'";

    /** What is Slovak in every language: the documents, Pritomnost, its mail, the invitation, the built-in printed values. */
    private const ALWAYS_SLOVAK = [
        'app/Documents/', 'app/Support/AmountInWords.php', 'app/Services/PritomnostGateway.php', 'app/Listeners/AskToApproveAbsences.php',
        'resources/views/latex/', 'resources/views/vendor/', 'resources/views/welcome.blade.php',
    ];

    private const SLOVAK_TEXTS = ['Slovenčina', 'Pre registráciu kliknite na tento odkaz: ', 'Pracovné cesty - registrácia',
        'Univerzita Komenského v Bratislave', 'Mlynská dolina',
        // Two halves of one constant, translated as a whole
        'Platnosť prihlásenia vypršala a formulár sa neodoslal. Prihláste sa znova; ', 'rozpísané údaje Vám formulár ponúkne obnoviť, prílohu treba vybrať znova.'];

    public function test_every_translated_text_has_its_english(): void
    {
        $missing = [];
        foreach ([...$this->sources('app'), ...$this->sources('resources/views')] as $path => $source) {
            preg_match_all('/(?:__|trans_choice)\(\s*'.self::TEXT.'/u', $source, $found);
            foreach ($found[1] as $text) {
                if (! array_key_exists(stripslashes($text), $this->english())) {
                    $missing[] = $path.': '.$text;
                }
            }
        }

        $this->assertSame([], $missing);
    }

    public function test_no_slovak_text_in_the_code_is_left_without_english(): void
    {
        $missing = [];
        foreach ($this->sources('app') as $path => $source) {
            preg_match_all('/'.self::TEXT.'/u', preg_replace('#^\s*(//|/?\*).*$#mu', '', $source), $found);
            foreach (array_map(stripslashes(...), $found[1]) as $text) {
                if (preg_match(self::SLOVAK_LETTER, $text) && ! isset($this->english()[$text]) && ! in_array($text, self::SLOVAK_TEXTS, true)) {
                    $missing[] = $path.': '.$text;
                }
            }
        }

        $this->assertSame([], $missing);
    }

    public function test_the_messages_and_field_names_of_the_forms_are_translated(): void
    {
        $untranslated = [];
        foreach ($this->sources('app/Http/Requests') as $path => $source) {
            preg_match_all('/function (?:messages|attributes)\(\).*?\n    \}/su', $source, $methods);
            foreach ($methods[0] as $method) {
                preg_match_all('/=> '.self::TEXT.'/u', $method, $found);
                $untranslated = [...$untranslated, ...array_map(static fn (string $text) => $path.': '.$text, $found[1])];
            }
        }

        $this->assertSame([], $untranslated);
    }

    public function test_no_slovak_text_in_the_templates_is_left_outside_the_translation(): void
    {
        $untranslated = [];
        foreach ($this->sources('resources/views') as $path => $source) {
            $rest = preg_replace(['/\{\{--.*?--\}\}/su', '#^\s*//.*$#mu', '/(?:__|trans_choice)\(\s*'.self::TEXT.'/u'], '', $source);
            foreach (explode("\n", $rest) as $line) {
                if (preg_match(self::SLOVAK_LETTER, $line)) {
                    $untranslated[] = $path.': '.trim($line);
                }
            }
        }

        $this->assertSame([], $untranslated);
    }

    public function test_labels_kept_in_lists_have_their_english(): void
    {
        $history = new ReflectionClass(TripHistory::class);
        $labels = [
            ...array_values($history->getConstant('LABELS')), ...array_values($history->getConstant('LINKS')),
            ...array_column(DocumentSettings::FIELDS, 0),
            ...Contribution::pluck('name'),
        ];

        $this->assertSame([], array_values(array_diff($labels, array_keys($this->english()))));
    }

    public function test_the_scripts_get_every_text_they_show(): void
    {
        $used = [];
        foreach (File::glob(public_path('js/*.js')) as $path) {
            preg_match_all("/\\bt\\('([^']+)'/u", File::get($path), $found);
            $used = [...$used, ...$found[1]];
        }

        $offered = array_keys(BrowserTexts::translated());
        $this->assertSame([], array_values(array_diff($used, $offered)));
        $this->assertSame([], array_values(array_diff($offered, $used)));
        Language::ENGLISH->during(fn () => $this->assertSame('Remove', BrowserTexts::translated()['Odstrániť']));
    }

    public function test_the_english_keeps_the_placeholders(): void
    {
        foreach ($this->english() as $slovak => $english) {
            preg_match_all('/(?<!\w):[a-z]+\b/u', explode('|', $slovak)[0], $expected);
            preg_match_all('/(?<!\w):[a-z]+\b/u', explode('|', $english)[0], $kept);

            $this->assertEqualsCanonicalizing($expected[0], $kept[0], $slovak);
        }
    }

    /** @return iterable<string, array{TripState}> */
    public static function states(): iterable
    {
        foreach (TripState::cases() as $state) {
            yield $state->name => [$state];
        }
    }

    #[DataProvider('states')]
    public function test_an_english_trip_page_has_no_slovak(TripState $state): void
    {
        $trip = BusinessTrip::factory()->create(['state' => $state]);

        $this->assertNoSlovakOn(route('trip.edit', $trip), $trip->user);
        $this->assertNoSlovakOn(route('trip.edit', $trip), User::factory()->secretariat()->create());
    }

    public function test_the_other_english_pages_have_no_slovak(): void
    {
        $admin = User::factory()->admin()->create();
        BusinessTrip::factory()->create();

        foreach (['homepage', 'trip.create', 'profile.edit', 'people.index', 'spp.manage', 'document-settings.edit', 'instructions'] as $page) {
            $this->assertNoSlovakOn(route($page), $admin);
        }
        $this->assertNoSlovakOn(route('people.edit', User::factory()->extern()->create()), $admin);
    }

    private function assertNoSlovakOn(string $url, User $reader): void
    {
        $reader->update(['language' => Language::ENGLISH]);
        $this->writeDataWithoutSlovakLetters();
        $html = $this->actingAs($reader->fresh())->get($url)->assertOk()->getContent();

        // The translations for the scripts have Slovak keys, the documents their Slovak name beside the English one
        $html = preg_replace(['#<script.*?</script>#su', '#\((Kontrolný list|Platobný príkaz|Čestné vyhlásenie|Správa|Formulár cesty|Dohoda)\)#u'], '', $html);
        $html = str_replace([Language::SLOVAK->ownName(), 'IČO', 'Prítomnosť na pracovisku', 'Prítomnosť na Pracovisku', ...$this->printedValues()], '', $html);
        $slovak = array_filter(array_map(trim(...), explode("\n", $html)), static fn (string $line) => preg_match(self::SLOVAK_LETTER, $line));

        $this->assertSame([], array_values($slovak), $url);
    }

    private function writeDataWithoutSlovakLetters(): void
    {
        User::query()->update(['first_name' => 'Jan', 'last_name' => 'Novak', 'academic_degrees' => null, 'address' => 'Street 1', 'department' => 'KAI']);
        BusinessTrip::query()->update(['place' => 'Brno']);
    }

    /** @return list<string> data, not texts of the application */
    private function printedValues(): array
    {
        return [...array_column(DocumentSettings::FIELDS, 1), ...Staff::pluck('position_name')->filter(), ...Staff::pluck('incumbent_name')->filter()];
    }

    /** @return array<string, string> path => content */
    private function sources(string $directory): array
    {
        return collect(File::allFiles(base_path($directory)))
            ->mapWithKeys(static fn ($file) => [$directory.'/'.$file->getRelativePathname() => $file->getContents()])
            ->reject(static fn (string $source, string $path) => Str::startsWith($path, self::ALWAYS_SLOVAK))
            ->all();
    }

    /** @return array<string, string> */
    private function english(): array
    {
        return once(static fn () => json_decode(File::get(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR));
    }
}
