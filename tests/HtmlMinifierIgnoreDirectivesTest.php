<?php

declare(strict_types=1);

/*
 * This file is part of the YahyaErturan\Minifier.
 *
 * (c) Yahya Erturan <root@yahyaerturan.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use PHPUnit\Framework\TestCase;
use YahyaErturan\Minifier\HtmlMinifier;
use YahyaErturan\Minifier\Options;

final class HtmlMinifierIgnoreDirectivesTest extends TestCase
{
    private function min(string $html, ?Options $opt = null): string
    {
        $m = new HtmlMinifier($opt ?? new Options());

        return $m->minify($html);
    }

    public function testRegionPairBypassesEverythingAndRemovesControls(): void
    {
        $html = <<<'HTML'
<div> before </div>
<!-- minify:off -->
<script>
  // tricky: contains a fake close
  const s = "</script>";
</script>
<style>
  .x {  margin :  0  ; }
</style>
<!-- minify:on -->
<div> after </div>
HTML;

        $out = $this->min($html);

        // Control comments removed
        $this->assertStringNotContainsString('minify:off', $out);
        $this->assertStringNotContainsString('minify:on', $out);

        // Inside region: untouched (no sentinel escape, no CSS minify)
        $this->assertStringContainsString('const s = "</script>";', $out);
        $this->assertStringContainsString('.x {  margin :  0  ; }', $out);

        // Outside region: content present and order preserved
        $this->assertStringContainsString('<div> before </div>', $out);
        $this->assertStringContainsString('<div> after </div>', $out);
        $this->assertTrue(
            strpos($out, '<div> before </div>') < strpos($out, '<div> after </div>'),
            'Expected the "before" block to precede the "after" block'
        );
    }

    public function testIgnoreNextForScriptIsRawAndCommentRemoved(): void
    {
        $html = <<<'HTML'
<!-- minify:ignore-next -->
<script>
  const a = "</script>"; // must remain unescaped because it's a raw one-shot
</script>
<p> x  y </p>
HTML;

        $out = $this->min($html);

        // Control comment removed
        $this->assertStringNotContainsString('minify:ignore-next', $out);

        // Script block untouched: no sentinel escape
        $this->assertStringContainsString('"</script>"', $out);

        // Outside script: normal minification
        $this->assertStringContainsString('<p> x y </p>', $out);
    }

    public function testPerTagDataMinifyOffKeepsSentinelButSkipsJsMinify(): void
    {
        $html = <<<'HTML'
<script data-minify="off">
// keep this comment
const s = "</script>";  // should be escaped to <\/script>
</script>
HTML;
        $out = $this->min($html);

        // Attribute stripped
        $this->assertStringNotContainsString('data-minify="off"', $out);

        // Comments preserved (no JS minify ran)
        $this->assertStringContainsString('// keep this comment', $out);

        // Sentinel applied (safety)
        $this->assertStringContainsString('"<\/script>"', $out);
    }

    public function testPerTagDataMinifyRawIsCompletelyUntouched(): void
    {
        $html = <<<'HTML'
<script data-minify="raw">
const s = "</script>"; // do not escape or minify
</script>
HTML;
        $out = $this->min($html);

        // Attribute stripped
        $this->assertStringNotContainsString('data-minify="raw"', $out);

        // No sentinel escape
        $this->assertStringContainsString('"</script>"', $out);

        // Original spacing preserved
        $this->assertStringContainsString('const s = "</script>"; // do not escape or minify', $out);
    }

    public function testStyleOffAndRaw(): void
    {
        $html = <<<'HTML'
<style>.a { color :  #000 ; } /*! keep */</style>
<style data-minify="off">.b { color :  #111 ; }</style>
<style data-minify="raw">.c { color :  #222 ; }</style>
HTML;
        $out = $this->min($html);

        // First style got minified (default path)
        $this->assertStringContainsString('.a{color:#000}/*! keep */', $out);

        // Off/raw preserved (attributes stripped)
        $this->assertStringNotContainsString('data-minify="off"', $out);
        $this->assertStringNotContainsString('data-minify="raw"', $out);
        $this->assertStringContainsString('.b { color :  #111 ; }', $out);
        $this->assertStringContainsString('.c { color :  #222 ; }', $out);
    }
}
