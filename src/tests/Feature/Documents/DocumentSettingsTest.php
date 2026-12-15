<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentType;
use App\Enums\PositionTitle;
use App\Models\BusinessTrip;
use App\Models\ConferenceFee;
use App\Models\PritomnostUser;
use App\Models\Staff;
use App\Models\User;
use Tests\DatabaseTestCase;
use Tests\Support\DocxText;
use Tests\Support\XlsxText;

/**
 * The secretariat keeps the names of the functionaries and the organisation details printed on the documents
 * (release 1.6, #212, decision of 12. 11. 2026: document content belongs to the secretariat).
 */
class DocumentSettingsTest extends DatabaseTestCase
{
    /** Personal number of the department chair, who approves absences in Pritomnost (production value). */
    private const ABSENCE_APPROVER = '10700490';

    private User $secretariat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->secretariat = User::factory()->secretariat()->create();
        PritomnostUser::factory()->create(['personal_id' => self::ABSENCE_APPROVER]);
    }

    public function test_the_secretariat_sees_functionaries_and_organisation_details(): void
    {
        $dean = Staff::where('position', PositionTitle::DEAN)->value('incumbent_name');

        $this->actingAs($this->secretariat)->get(route('document-settings.edit'))
            ->assertOk()
            ->assertSee($dean)
            ->assertSee('Univerzita Komenského v Bratislave')
            ->assertSee('1/2023');
    }

    public function test_each_functionary_says_which_role_it_is_and_where_it_is_printed(): void
    {
        $response = $this->actingAs($this->secretariat)->get(route('document-settings.edit'))->assertOk();

        foreach (PositionTitle::cases() as $position) {
            $response->assertSee($position->role())->assertSee($position->printedOn());
        }
        $response->assertSee('Vedúci katedry')->assertSee('Rozpočtár');
    }

    public function test_the_secretariat_sees_who_approves_absences(): void
    {
        $this->actingAs($this->secretariat)->get(route('document-settings.edit'))
            ->assertOk()
            ->assertSee('name="staff['.PositionTitle::DAI_CHAIR->value.'][personal_id]"', false)
            ->assertSee(self::ABSENCE_APPROVER);
    }

    public function test_the_secretariat_changes_who_approves_absences(): void
    {
        PritomnostUser::factory()->create(['personal_id' => '10700777']);

        $this->actingAs($this->secretariat)
            ->put(route('document-settings.update'), $this->form(['staff' => [PositionTitle::DAI_CHAIR->value => [
                'position_name' => 'vedúca KAI', 'incumbent_name' => 'doc. Nová Vedúca', 'personal_id' => '10700777',
            ]]]))
            ->assertSessionHasNoErrors();

        $this->assertSame('10700777', Staff::where('position', PositionTitle::DAI_CHAIR)->value('personal_id'));
    }

    public function test_the_absence_approver_must_be_known_to_pritomnost(): void
    {
        $this->actingAs($this->secretariat)
            ->put(route('document-settings.update'), $this->form(['staff' => [PositionTitle::DAI_CHAIR->value => [
                'position_name' => 'vedúca KAI', 'incumbent_name' => 'doc. Nová Vedúca', 'personal_id' => '10799998',
            ]]]))
            ->assertSessionHasErrors([
                'staff.'.PositionTitle::DAI_CHAIR->value.'.personal_id' => 'V Prítomnosti nie je nikto s osobným číslom 10799998.',
            ]);
    }

    public function test_without_an_absence_approver_nobody_would_be_asked_to_approve(): void
    {
        $this->actingAs($this->secretariat)
            ->put(route('document-settings.update'), $this->form(['staff' => [PositionTitle::DAI_CHAIR->value => [
                'position_name' => 'vedúca KAI', 'incumbent_name' => 'doc. Nová Vedúca', 'personal_id' => '',
            ]]]))
            ->assertSessionHasErrors('staff.'.PositionTitle::DAI_CHAIR->value.'.personal_id');
    }

    public function test_a_traveller_may_not_change_the_document_settings(): void
    {
        $traveller = User::factory()->employee()->create();

        $this->actingAs($traveller)->get(route('document-settings.edit'))->assertForbidden();
        $this->actingAs($traveller)->put(route('document-settings.update'), $this->form())->assertForbidden();
    }

    public function test_the_secretariat_renames_a_functionary(): void
    {
        $this->actingAs($this->secretariat)
            ->put(route('document-settings.update'), $this->form(['staff' => [PositionTitle::DEAN->value => [
                'position_name' => 'dekan fakulty', 'incumbent_name' => 'prof. Nový Dekan',
            ]]]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('document-settings.edit'));

        $this->assertSame('prof. Nový Dekan', Staff::where('position', PositionTitle::DEAN)->value('incumbent_name'));
    }

    public function test_a_functionary_needs_a_name(): void
    {
        $this->actingAs($this->secretariat)
            ->put(route('document-settings.update'), $this->form(['staff' => [PositionTitle::DEAN->value => [
                'position_name' => 'dekan fakulty', 'incumbent_name' => '',
            ]]]))
            ->assertSessionHasErrors(['staff.'.PositionTitle::DEAN->value.'.incumbent_name' => 'Pole meno s titulmi je povinné.']);
    }

    public function test_the_vat_rate_is_a_number(): void
    {
        $this->actingAs($this->secretariat)
            ->put(route('document-settings.update'), $this->form(['settings' => ['vat_rate' => '23 %']]))
            ->assertSessionHasErrors(['settings.vat_rate' => 'Sadzba DPH v % (Kontrolný list) musí byť číslo.']);
    }

    public function test_a_personal_number_fits_the_trip_form(): void
    {
        $this->actingAs($this->secretariat)
            ->put(route('document-settings.update'), $this->form(['settings' => ['personal_number_student' => '12345678901']]))
            ->assertSessionHasErrors('settings.personal_number_student');
    }

    public function test_changed_organisation_details_are_printed(): void
    {
        $this->skipWithoutPdfLatex();
        $this->actingAs($this->secretariat)
            ->put(route('document-settings.update'), $this->form(['settings' => [
                'university_name' => 'Univerzita Komenského',
                'address_street' => 'Ilkovičova 6',
                'internal_regulation' => '7/2026',
            ]]))
            ->assertSessionHasNoErrors();
        $trip = BusinessTrip::factory()->confirmed()->create(['conference_fee_id' => ConferenceFee::factory()]);

        $order = XlsxText::of($this->export($trip, DocumentType::PAYMENT_ORDER));
        $sheet = DocxText::of($this->export($trip, DocumentType::CONTROL_SHEET));

        $this->assertStringContainsString('Ilkovičova 6', $order);
        $this->assertStringContainsString('7/2026', $sheet);
    }

    public function test_documents_print_the_present_values_when_nothing_was_changed(): void
    {
        $this->skipWithoutPdfLatex();
        $trip = BusinessTrip::factory()->confirmed()->create(['conference_fee_id' => ConferenceFee::factory()]);

        $this->assertStringContainsString('Mlynská dolina', XlsxText::of($this->export($trip, DocumentType::PAYMENT_ORDER)));
        $this->assertStringContainsString('1/2023', DocxText::of($this->export($trip, DocumentType::CONTROL_SHEET)));
    }

    // ----------------------------------------------------------------------------------------------

    /** The whole form as the screen sends it, with the present values unless overridden. */
    private function form(array $overrides = []): array
    {
        $staff = Staff::all()->mapWithKeys(fn (Staff $person) => [$person->position->value => [
            'position_name' => $person->position_name, 'incumbent_name' => $person->incumbent_name,
        ]])->all();
        $staff[PositionTitle::DAI_CHAIR->value]['personal_id'] = self::ABSENCE_APPROVER;
        $settings = [
            'university_name' => 'Univerzita Komenského v Bratislave',
            'faculty_name' => 'Fakulta matematiky, fyziky a informatiky',
            'address_street' => 'Mlynská dolina',
            'address_city' => '842 48 Bratislava',
            'internal_regulation' => '1/2023',
            'account_domestic' => '631001',
            'account_foreign' => '631002',
            'funding_source' => '111',
            'vat_rate' => '23',
            'organisational_unit' => 'Katedra aplikovanej informatiky',
            'personal_number_student' => '10790002',
            'personal_number_extern' => '10790004',
        ];

        return [
            'staff' => array_replace($staff, $overrides['staff'] ?? []),
            'settings' => array_replace($settings, $overrides['settings'] ?? []),
        ];
    }

    private function export(BusinessTrip $trip, DocumentType $document)
    {
        return $this->actingAs($trip->user)
            ->get(route('trip.export', ['trip' => $trip, 'fileType' => $document->value]))->assertOk();
    }

    private function skipWithoutPdfLatex(): void
    {
        if (! is_executable(config('laratex.binPath'))) {
            $this->markTestSkipped('pdflatex is not installed at '.config('laratex.binPath'));
        }
    }
}
