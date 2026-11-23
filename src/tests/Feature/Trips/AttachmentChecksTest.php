<?php

namespace Tests\Feature\Trips;

use App\Models\BusinessTrip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_the_original_name_of_the_file_is_kept(): void
    {
        $this->submitWith(UploadedFile::fake()->create('Pozvánka.pdf', 200, 'application/pdf'))->assertSessionHasNoErrors();

        $this->assertSame('Pozvánka.pdf', BusinessTrip::sole()->upload_original_name);
    }

    public function test_a_name_too_long_to_keep_is_refused_and_no_trip_is_created(): void
    {
        $this->submitWith(UploadedFile::fake()->create(str_repeat('a', 252).'.pdf', 200, 'application/pdf'))
            ->assertSessionHasErrors('upload_name');

        $this->assertSame(0, BusinessTrip::count());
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

    /**
     * What real files of the allowed types look like inside: the content decides what the server
     * guesses, not the name, so a Word file is a ZIP or an OLE container, an Outlook message an OLE container.
     */
    public static function realFilesOfAllowedTypes(): array
    {
        $ole = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 504);
        $zip = "PK\x03\x04".str_repeat("\0", 26).'[Content_Types].xml';

        return [
            'pdf' => ['pozvanka.pdf', "%PDF-1.4\n%âãÏÓ\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"],
            'png' => ['plagat.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==')],
            'jpg' => ['foto.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00".str_repeat("\0", 100)."\xFF\xD9"],
            'heic' => ['foto.heic', "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic".str_repeat("\0", 64)],
            'docx' => ['program.docx', $zip],
            'odt' => ['program.odt', "PK\x03\x04".str_repeat("\0", 26).'mimetypeapplication/vnd.oasis.opendocument.text'],
            'doc' => ['program.doc', $ole],
            'msg' => ['pozvanka.msg', $ole],
            'eml' => ['pozvanka.eml', "From: a@example.com\r\nTo: b@example.com\r\nSubject: Pozvánka\r\nMIME-Version: 1.0\r\n\r\nText"],
            'txt' => ['poznamka.txt', 'Program konferencie'],
        ];
    }

    #[DataProvider('realFilesOfAllowedTypes')]
    public function test_a_real_file_of_an_allowed_type_is_accepted(string $fileName, string $content): void
    {
        Storage::fake('uploads');
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'upload_name' => $this->uploadedFileWithContent($fileName, $content),
        ]));

        $response->assertSessionHasNoErrors();
        $this->assertNotNull(BusinessTrip::sole()->upload_name);
    }

    public static function harmfulContentUnderAnAllowedName(): array
    {
        return [
            'php script' => ['pozvanka.pdf', '<?php echo "hi"; ?>'],
            'web page' => ['program.txt', '<html><body><script>alert(1)</script></body></html>'],
            'linux program' => ['foto.jpg', (string) file_get_contents('/bin/true')],
            'windows program' => ['program.doc', 'MZ'.str_repeat("\0", 58)."\x40\0\0\0".str_repeat("\0", 64).'PE'."\0\0"],
        ];
    }

    #[DataProvider('harmfulContentUnderAnAllowedName')]
    public function test_harmful_content_under_an_allowed_name_is_refused(string $fileName, string $content): void
    {
        Storage::fake('uploads');
        $traveller = User::factory()->employee()->create();

        $response = $this->actingAs($traveller)->post(route('trip.store'), TripForm::filledInFor($traveller, [
            'upload_name' => $this->uploadedFileWithContent($fileName, $content),
        ]));

        $response->assertSessionHasErrors('upload_name');
        $this->assertSame(0, BusinessTrip::count());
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
            ->assertSee('accept=".pdf,.jpg,.jpeg,.png,.heic,.doc,.docx,.odt,.xls,.xlsx,.ods,.txt,.eml,.msg"', false)
            ->assertSee('Najviac 10 MB; PDF, obrázok, dokument, tabuľka alebo e-mail.');
    }

    /**
     * A real uploaded file (not UploadedFile::fake(), whose type follows the name), so the server
     * judges it by its content as it does in production.
     */
    private function uploadedFileWithContent(string $fileName, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $content);

        return new UploadedFile($path, $fileName, null, UPLOAD_ERR_OK, true);
    }
}
