<?php

namespace Tests\Feature\Ux;

use App\Models\User;
use DOMDocument;
use Illuminate\Support\Facades\File;
use Tests\DatabaseTestCase;

/**
 * The main Apache in front of the application rewrites every page with mod_proxy_html, which parses it with
 * libxml2. libxml2 does not accept an attribute name starting with "@": `<button @click="show = false">`
 * comes out as `<button false>` and the button does nothing in production (15 Dec 2026, "Rozumiem" did not
 * close the warning). Alpine's long form `x-on:click` survives.
 */
class ProxySafeMarkupTest extends DatabaseTestCase
{
    private const ALPINE_SHORTHAND_EVENT = '/\s@[a-z][\w.:-]*\s*=\s*"/i';

    public function test_no_template_uses_the_at_sign_shorthand_for_alpine_events(): void
    {
        $offending = collect(File::allFiles(resource_path('views')))
            ->filter(fn ($file) => preg_match(self::ALPINE_SHORTHAND_EVENT, $file->getContents()))
            ->map(fn ($file) => $file->getRelativePathname())
            ->values()
            ->all();

        $this->assertSame([], $offending, 'Use x-on:… instead of @…: mod_proxy_html drops the @ attributes.');
    }

    public function test_the_warning_still_closes_after_the_proxy_rewrote_the_page(): void
    {
        $page = $this->actingAs(User::factory()->employee()->create())
            ->withSession(['warning' => 'Cesta je pridaná neskoro.'])
            ->get(route('homepage'))
            ->getContent();

        $this->assertStringContainsString('x-on:click="show = false"', $this->asRewrittenByTheProxy($page));
    }

    /** What libxml2's HTML parser, used by mod_proxy_html, makes of the page. */
    private function asRewrittenByTheProxy(string $html): string
    {
        $document = new DOMDocument;
        @$document->loadHTML($html);

        return $document->saveHTML();
    }
}
