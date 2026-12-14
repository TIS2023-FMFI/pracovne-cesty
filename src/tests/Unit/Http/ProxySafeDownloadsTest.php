<?php

namespace Tests\Unit\Http;

use App\Http\Middleware\ProxySafeDownloads;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The main Apache in front of Cesty (mod_proxy_html with mod_xml2enc) re-encodes every response whose type
 * mentions xml as if it were Latin-1 text, which corrupts Word and Excel files on their way to the browser.
 */
class ProxySafeDownloadsTest extends TestCase
{
    public static function officeTypes(): array
    {
        return [
            'Word' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'Excel' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'an XML receipt' => ['application/xml'],
        ];
    }

    #[DataProvider('officeTypes')]
    public function test_a_downloaded_file_of_an_xml_type_goes_as_plain_bytes(string $type): void
    {
        $response = $this->passThrough($type, 'attachment; filename=list.docx');

        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename=list.docx', $response->headers->get('Content-Disposition'));
    }

    public function test_a_pdf_keeps_its_type(): void
    {
        $response = $this->passThrough('application/pdf', 'attachment; filename=form.pdf');

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_a_page_keeps_its_type_even_when_it_mentions_xml(): void
    {
        $response = $this->passThrough('application/xhtml+xml', null);

        $this->assertSame('application/xhtml+xml', $response->headers->get('Content-Type'));
    }

    private function passThrough(string $type, ?string $disposition): Response
    {
        $headers = array_filter(['Content-Type' => $type, 'Content-Disposition' => $disposition]);

        return (new ProxySafeDownloads)->handle(new Request, static fn () => new Response('bytes', 200, $headers));
    }
}
