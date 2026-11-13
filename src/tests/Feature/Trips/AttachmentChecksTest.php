<?php

namespace Tests\Feature\Trips;

use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\DatabaseTestCase;
use Tests\Support\TripForm;

/**
 * Which attachments the new-trip form accepts, and that a refused one never ends in a silently saved trip.
 */
class AttachmentChecksTest extends DatabaseTestCase
{
    private const OVER_LIMIT_KILOBYTES = 10241;

    private function submitWith(UploadedFile $file)
    {
        Storage::fake('uploads');
        $traveller = User::factory()->employee()->create();

        return $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'upload_name' => $file,
        ]));
    }

    public function test_a_pdf_is_stored(): void
    {
        $this->submitWith(UploadedFile::fake()->create('x.pdf', 200, 'application/pdf'))->assertSessionHasNoErrors();

        Storage::disk('uploads')->assertExists(BusinessTrip::sole()->upload_name);
    }

    /**
     * @dataProvider forbiddenFiles
     */
    public function test_an_executable_or_script_is_refused_and_no_trip_is_created(string $name): void
    {
        $this->submitWith(UploadedFile::fake()->create($name, 5))->assertSessionHasErrors('upload_name');

        $this->assertSame(0, BusinessTrip::count());
    }

    public static function forbiddenFiles(): array
    {
        return ['exe' => ['x.exe'], 'php' => ['shell.php']];
    }

    public function test_a_file_over_ten_megabytes_is_refused(): void
    {
        $this->submitWith(UploadedFile::fake()->create('big.pdf', self::OVER_LIMIT_KILOBYTES, 'application/pdf'))
            ->assertSessionHasErrors('upload_name');

        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_a_failed_upload_is_refused_instead_of_saving_the_trip_without_it(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        $failed = new UploadedFile($path, 'x.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);

        $this->submitWith($failed)->assertSessionHasErrors('upload_name');

        $this->assertSame(0, BusinessTrip::count());
    }

    public function test_the_create_form_offers_only_the_allowed_types_and_explains_the_limit(): void
    {
        $this->actingAs(User::factory()->employee()->create())->get(route('trip.create'))
            ->assertSee('accept=".pdf,.jpg,.jpeg,.png,.heic,.doc,.docx,.odt,.txt,.eml,.msg"', false)
            ->assertSee('Najviac 10 MB; PDF, obrázok, dokument alebo e-mail.');
    }
}
