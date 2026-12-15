<?php

namespace Tests\Feature\Spp;

use App\Enums\SppStatus;
use App\Models\SppSymbol;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

/**
 * Management of SPP symbols by the secretariat: listing, creating, editing, (de)activating.
 */
class SppSymbolManagementTest extends DatabaseTestCase
{
    private const SYMBOL = 'A-123456';

    private const OTHER_SYMBOL = 'B-654321';

    private const UNKNOWN_ID = 999999;

    private const MAX_SYMBOL_LENGTH = 30;

    private const MAX_REGION_LENGTH = 10;

    private const MAX_CENTRE_LENGTH = 10;

    private const MAX_AGENCY_LENGTH = 100;

    private const MAX_ACRONYM_LENGTH = 10;

    // Management page ----------------------------------------------------------------------------

    public function test_management_page_lists_active_and_deactivated_symbols_separately(): void
    {
        $active = SppSymbol::factory()->active()->create(['spp_symbol' => self::SYMBOL]);
        $deactivated = SppSymbol::factory()->state(['status' => SppStatus::DEACTIVATED])->create(['spp_symbol' => self::OTHER_SYMBOL]);

        $response = $this->asSecretariat()->get(route('spp.manage'));

        $response->assertOk();
        $response->assertViewIs('spp.manage');
        $this->assertSame([$active->id => self::SYMBOL], $response->viewData('spp_symbols')->all());
        $this->assertSame([$deactivated->id => self::OTHER_SYMBOL], $response->viewData('deactivated_symbols')->all());
    }

    public function test_management_page_offers_all_users_as_grantees(): void
    {
        $employee = User::factory()->employee()->create();

        $response = $this->asSecretariat()->get(route('spp.manage'));

        $this->assertContains($employee->id, $response->viewData('all_users')->pluck('id'));
        $this->assertCount(User::count(), $response->viewData('all_users'));
    }

    public function test_management_page_is_not_in_edit_mode(): void
    {
        $response = $this->asSecretariat()->get(route('spp.manage'));

        $response->assertViewMissing('editing_spp');
    }

    // Creating -----------------------------------------------------------------------------------

    public function test_a_symbol_keeps_its_own_funding_source_and_empty_means_the_default(): void
    {
        $this->asSecretariat()->post(route('spp.store'), $this->validForm(['source' => '1AC1']))->assertSessionHasNoErrors();
        $this->asSecretariat()->post(route('spp.store'), $this->validForm(['spp_symbol' => self::OTHER_SYMBOL, 'source' => '']))
            ->assertSessionHasNoErrors();

        $this->assertSame('1AC1', SppSymbol::where('spp_symbol', self::SYMBOL)->value('source'));
        $this->assertNull(SppSymbol::where('spp_symbol', self::OTHER_SYMBOL)->value('source'));
    }

    public function test_the_form_names_the_default_funding_source(): void
    {
        $this->asSecretariat()->get(route('spp.manage'))->assertViewHas('default_funding_source', '111');
    }

    public function test_the_funding_source_of_a_symbol_can_be_changed(): void
    {
        $symbol = SppSymbol::factory()->active()->create(['spp_symbol' => self::SYMBOL]);

        $this->asSecretariat()->put(route('spp.update', $symbol->id), $this->validForm(['source' => '131L']))
            ->assertSessionHasNoErrors();

        $this->assertSame('131L', $symbol->fresh()->source);
    }

    public function test_secretariat_creates_a_symbol_that_is_active_from_the_start(): void
    {
        $grantee = User::factory()->employee()->create();

        $response = $this->asSecretariat()->post(route('spp.store'), $this->validForm(['grantee' => $grantee->id]));

        $response->assertRedirect(route('spp.manage'));
        $response->assertSessionHas('message');
        $symbol = SppSymbol::where('spp_symbol', self::SYMBOL)->firstOrFail();
        $this->assertSame(SppStatus::ACTIVE, $symbol->fresh()->status);
        $this->assertSame($grantee->id, $symbol->grantee);
        $this->assertSame('Agentura', $symbol->agency);
        $this->assertSame('ACR-1', $symbol->acronym);
    }

    public static function formsMissingARequiredField(): array
    {
        return [
            'symbol' => ['spp_symbol'],
            'functional region' => ['functional_region'],
            'financial centre' => ['financial_centre'],
            'grantee' => ['grantee'],
        ];
    }

    #[DataProvider('formsMissingARequiredField')]
    public function test_creating_requires_the_field(string $field): void
    {
        $form = $this->validForm();
        unset($form[$field]);

        $response = $this->asSecretariat()->post(route('spp.store'), $form);

        $response->assertSessionHasErrors($field);
        $this->assertSame(0, SppSymbol::count());
    }

    public static function formsExceedingALengthLimit(): array
    {
        return [
            'symbol' => ['spp_symbol', self::MAX_SYMBOL_LENGTH],
            'functional region' => ['functional_region', self::MAX_REGION_LENGTH],
            'financial centre' => ['financial_centre', self::MAX_CENTRE_LENGTH],
            'agency' => ['agency', self::MAX_AGENCY_LENGTH],
            'acronym' => ['acronym', self::MAX_ACRONYM_LENGTH],
        ];
    }

    #[DataProvider('formsExceedingALengthLimit')]
    public function test_creating_rejects_a_value_one_character_over_the_limit(string $field, int $limit): void
    {
        $tooLong = $this->validForm([$field => str_repeat('x', $limit + 1)]);
        $atLimit = $this->validForm([$field => str_repeat('y', $limit), 'spp_symbol' => self::OTHER_SYMBOL]);

        $rejected = $this->asSecretariat()->post(route('spp.store'), $tooLong);
        $rejected->assertSessionHasErrors($field);

        $accepted = $this->post(route('spp.store'), $atLimit);

        $accepted->assertSessionHasNoErrors();
        $this->assertSame(1, SppSymbol::count());
    }

    public function test_creating_rejects_a_symbol_that_already_exists(): void
    {
        SppSymbol::factory()->active()->create(['spp_symbol' => self::SYMBOL]);

        $response = $this->asSecretariat()->post(route('spp.store'), $this->validForm());

        $response->assertSessionHasErrors('spp_symbol');
        $this->assertSame(1, SppSymbol::count());
    }

    public function test_creating_rejects_an_unknown_grantee(): void
    {
        $response = $this->asSecretariat()->post(route('spp.store'), $this->validForm(['grantee' => self::UNKNOWN_ID]));

        $response->assertSessionHasErrors('grantee');
        $this->assertSame(0, SppSymbol::count());
    }

    public static function projectFieldsTheDatabaseRequires(): array
    {
        return ['agency' => ['agency'], 'acronym' => ['acronym']];
    }

    #[DataProvider('projectFieldsTheDatabaseRequires')]
    public function test_creating_without_agency_or_acronym_is_rejected(string $field): void
    {
        $form = $this->validForm();
        unset($form[$field]);

        $response = $this->asSecretariat()->post(route('spp.store'), $form);

        $response->assertSessionHasErrors($field);
        $this->assertSame(0, SppSymbol::count());
    }

    #[DataProvider('projectFieldsTheDatabaseRequires')]
    public function test_updating_without_agency_or_acronym_is_rejected(string $field): void
    {
        $symbol = SppSymbol::factory()->active()->create();
        $before = $symbol->fresh()->$field;
        $form = $this->validForm(['spp_symbol' => $symbol->spp_symbol]);
        unset($form[$field]);

        $response = $this->asSecretariat()->put(route('spp.update', $symbol->id), $form);

        $response->assertSessionHasErrors($field);
        $this->assertSame($before, $symbol->fresh()->$field);
    }

    // Editing ------------------------------------------------------------------------------------

    public function test_edit_page_hands_the_selected_symbol_to_the_form(): void
    {
        $symbol = SppSymbol::factory()->active()->create();

        $response = $this->asSecretariat()->get(route('spp.edit', $symbol->id));

        $response->assertOk();
        $response->assertViewIs('spp.manage');
        $this->assertTrue($symbol->is($response->viewData('editing_spp')));
    }

    public function test_edit_page_still_lists_active_and_deactivated_symbols(): void
    {
        $active = SppSymbol::factory()->active()->create();
        $deactivated = SppSymbol::factory()->state(['status' => SppStatus::DEACTIVATED])->create();

        $response = $this->asSecretariat()->get(route('spp.edit', $active->id));

        $this->assertSame([$active->id], $response->viewData('spp_symbols')->keys()->all());
        $this->assertSame([$deactivated->id], $response->viewData('deactivated_symbols')->keys()->all());
    }

    public function test_edit_page_of_an_unknown_symbol_is_not_found(): void
    {
        $response = $this->asSecretariat()->get(route('spp.edit', self::UNKNOWN_ID));

        $response->assertNotFound();
    }

    // Updating -----------------------------------------------------------------------------------

    public function test_secretariat_updates_a_symbol(): void
    {
        $symbol = SppSymbol::factory()->active()->create(['spp_symbol' => self::SYMBOL]);
        $newGrantee = User::factory()->employee()->create();
        $form = $this->validForm(['spp_symbol' => self::OTHER_SYMBOL, 'grantee' => $newGrantee->id, 'acronym' => 'NEW-1']);

        $response = $this->asSecretariat()->put(route('spp.update', $symbol->id), $form);

        $response->assertRedirect(route('spp.manage'));
        $response->assertSessionHas('message');
        $symbol->refresh();
        $this->assertSame(self::OTHER_SYMBOL, $symbol->spp_symbol);
        $this->assertSame($newGrantee->id, $symbol->grantee);
        $this->assertSame('NEW-1', $symbol->acronym);
    }

    public function test_updating_a_symbol_may_keep_its_own_symbol_text(): void
    {
        $symbol = SppSymbol::factory()->active()->create(['spp_symbol' => self::SYMBOL]);

        $response = $this->asSecretariat()->put(route('spp.update', $symbol->id), $this->validForm(['agency' => 'Changed']));

        $response->assertSessionHasNoErrors();
        $this->assertSame('Changed', $symbol->fresh()->agency);
    }

    public function test_updating_rejects_the_symbol_text_of_another_symbol(): void
    {
        $symbol = SppSymbol::factory()->active()->create(['spp_symbol' => self::SYMBOL]);
        SppSymbol::factory()->active()->create(['spp_symbol' => self::OTHER_SYMBOL]);

        $response = $this->asSecretariat()->put(route('spp.update', $symbol->id), $this->validForm(['spp_symbol' => self::OTHER_SYMBOL]));

        $response->assertSessionHasErrors('spp_symbol');
        $this->assertSame(self::SYMBOL, $symbol->fresh()->spp_symbol);
    }

    #[DataProvider('formsMissingARequiredField')]
    public function test_updating_requires_the_field(string $field): void
    {
        $symbol = SppSymbol::factory()->active()->create(['spp_symbol' => self::SYMBOL]);
        $form = $this->validForm();
        unset($form[$field]);

        $response = $this->asSecretariat()->put(route('spp.update', $symbol->id), $form);

        $response->assertSessionHasErrors($field);
    }

    #[DataProvider('formsExceedingALengthLimit')]
    public function test_updating_rejects_a_value_one_character_over_the_limit(string $field, int $limit): void
    {
        $symbol = SppSymbol::factory()->active()->create(['spp_symbol' => self::SYMBOL]);

        $rejected = $this->asSecretariat()->put(route('spp.update', $symbol->id), $this->validForm([$field => str_repeat('x', $limit + 1)]));
        $rejected->assertSessionHasErrors($field);

        $accepted = $this->put(route('spp.update', $symbol->id), $this->validForm([$field => str_repeat('y', $limit)]));

        $accepted->assertSessionHasNoErrors();
    }

    public function test_updating_rejects_an_unknown_grantee(): void
    {
        $symbol = SppSymbol::factory()->active()->create();

        $response = $this->asSecretariat()->put(route('spp.update', $symbol->id), $this->validForm(['grantee' => self::UNKNOWN_ID]));

        $response->assertSessionHasErrors('grantee');
    }

    public function test_updating_does_not_change_the_status(): void
    {
        $symbol = SppSymbol::factory()->state(['status' => SppStatus::DEACTIVATED])->create(['spp_symbol' => self::SYMBOL]);

        $this->asSecretariat()->put(route('spp.update', $symbol->id), $this->validForm(['status' => SppStatus::ACTIVE->value]));

        $this->assertSame(SppStatus::DEACTIVATED, $symbol->fresh()->status);
    }

    public function test_updating_an_unknown_symbol_with_a_valid_form_is_not_found(): void
    {
        $response = $this->asSecretariat()->put(route('spp.update', self::UNKNOWN_ID), $this->validForm());

        $response->assertNotFound();
        $this->assertSame(0, SppSymbol::count());
    }

    // Deactivating and activating ----------------------------------------------------------------

    public function test_secretariat_deactivates_a_symbol(): void
    {
        $symbol = SppSymbol::factory()->active()->create();
        $untouched = SppSymbol::factory()->active()->create();

        $response = $this->asSecretariat()->put(route('spp.deactivate'), ['spp' => $symbol->id]);

        $response->assertRedirect(route('spp.manage'));
        $response->assertSessionHas('message');
        $this->assertSame(SppStatus::DEACTIVATED, $symbol->fresh()->status);
        $this->assertSame(SppStatus::ACTIVE, $untouched->fresh()->status);
    }

    public function test_secretariat_activates_a_symbol(): void
    {
        $symbol = SppSymbol::factory()->state(['status' => SppStatus::DEACTIVATED])->create();
        $untouched = SppSymbol::factory()->state(['status' => SppStatus::DEACTIVATED])->create();

        $response = $this->asSecretariat()->put(route('spp.activate'), ['spp' => $symbol->id]);

        $response->assertRedirect(route('spp.manage'));
        $response->assertSessionHas('message');
        $this->assertSame(SppStatus::ACTIVE, $symbol->fresh()->status);
        $this->assertSame(SppStatus::DEACTIVATED, $untouched->fresh()->status);
    }

    public function test_deactivating_an_already_deactivated_symbol_keeps_it_deactivated(): void
    {
        $symbol = SppSymbol::factory()->state(['status' => SppStatus::DEACTIVATED])->create();

        $response = $this->asSecretariat()->put(route('spp.deactivate'), ['spp' => $symbol->id]);

        $response->assertSessionHasNoErrors();
        $this->assertSame(SppStatus::DEACTIVATED, $symbol->fresh()->status);
    }

    public static function statusChangingRoutes(): array
    {
        return ['deactivate' => ['spp.deactivate'], 'activate' => ['spp.activate']];
    }

    #[DataProvider('statusChangingRoutes')]
    public function test_changing_status_requires_a_symbol(string $routeName): void
    {
        $response = $this->asSecretariat()->put(route($routeName), []);

        $response->assertSessionHasErrors('spp');
    }

    #[DataProvider('statusChangingRoutes')]
    public function test_changing_status_of_an_unknown_symbol_is_a_validation_error(string $routeName): void
    {
        $symbol = SppSymbol::factory()->active()->create();

        $response = $this->asSecretariat()->put(route($routeName), ['spp' => self::UNKNOWN_ID]);

        $response->assertSessionHasErrors('spp');
        $this->assertSame(SppStatus::ACTIVE, $symbol->fresh()->status);
    }

    // Access control -----------------------------------------------------------------------------

    /** @return array<string, array{string, string, array}> */
    public static function protectedRoutes(): array
    {
        return [
            'management page' => ['get', 'spp.manage', []],
            'store' => ['post', 'spp.store', []],
            'deactivate' => ['put', 'spp.deactivate', []],
            'activate' => ['put', 'spp.activate', []],
            'edit' => ['get', 'spp.edit', ['id' => 1]],
            'update' => ['put', 'spp.update', ['id' => 1]],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_a_traveller_is_forbidden(string $method, string $routeName, array $parameters): void
    {
        $symbol = SppSymbol::factory()->active()->create();

        $response = $this->actingAs(User::factory()->employee()->create())
            ->{$method}(route($routeName, $parameters ? ['id' => $symbol->id] : []), $this->validForm());

        $response->assertForbidden();
        $this->assertSame(SppStatus::ACTIVE, $symbol->fresh()->status);
        $this->assertSame(1, SppSymbol::count());
    }

    #[DataProvider('protectedRoutes')]
    public function test_a_guest_is_sent_to_log_in(string $method, string $routeName, array $parameters): void
    {
        $symbol = SppSymbol::factory()->active()->create();

        $response = $this->{$method}(route($routeName, $parameters ? ['id' => $symbol->id] : []), $this->validForm());

        $response->assertRedirect(route('homepage'));
        $this->assertSame(1, SppSymbol::count());
    }

    public function test_the_secretariat_is_let_through_to_the_management_and_edit_pages(): void
    {
        $symbol = SppSymbol::factory()->active()->create();

        $this->asSecretariat();

        $this->get(route('spp.manage'))->assertOk();
        $this->get(route('spp.edit', $symbol->id))->assertOk();
    }

    // --------------------------------------------------------------------------------------------

    private function asSecretariat(): static
    {
        return $this->actingAs(User::factory()->secretariat()->create());
    }

    /** A complete, valid form; its grantee is an employee created on demand. */
    private function validForm(array $overrides = []): array
    {
        return array_merge([
            'spp_symbol' => self::SYMBOL,
            'functional_region' => '01234',
            'financial_centre' => '107240',
            'grantee' => User::factory()->employee()->create()->id,
            'agency' => 'Agentura',
            'acronym' => 'ACR-1',
        ], $overrides);
    }
}
