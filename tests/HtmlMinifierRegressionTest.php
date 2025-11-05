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

final class HtmlMinifierRegressionTest extends TestCase
{
    public function testTemplateLiteralInterpolationAndRegexVsDivision(): void
    {
        $min = new HtmlMinifier(new Options());
        $html = <<<'HTML'
<script>
const x = `a-${1+2}-b`;
if(a){doSomething()}/x/.test('ok'); // regex after }
</script>
HTML;
        $out = $min->minify($html);
        $this->assertStringContainsString('`a-${1+2}-b`', $out);
        $this->assertStringContainsString('}/x/.test', $out);
    }

    public function testEscapesClosingScriptInJsonAndJs(): void
    {
        $min = new HtmlMinifier(new Options());
        $html = <<<'HTML'
<script type="application/ld+json">{"text":"</script> inside JSON"}</script>
<script>const s = "</script> in code";</script>
HTML;
        $out = $min->minify($html);
        $this->assertStringContainsString('<\/script> inside JSON', $out);
        $this->assertStringContainsString('"<\/script> in code"', $out);
    }

    public function testTripleBraceBeatsDoubleBrace(): void
    {
        $min = new HtmlMinifier(new Options());
        $html = <<<'HTML'
<div>{{{ raw_html }}}</div>
HTML;
        $out = $min->minify($html);
        $this->assertStringContainsString('{{{ raw_html }}}', $out);
    }
}
