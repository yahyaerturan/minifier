<?php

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

final class HtmlMinifierEdgeCasesTest extends TestCase
{
    private function runMinify(string $html): string
    {
        $m = new HtmlMinifier(new Options());

        return $m->minify($html);
    }

    public function testIgnoresClosingTagInsideComments(): void
    {
        $html = '<script>// </script> in line
/* </script> in block */ const a=1;</script>';
        $out = $this->runMinify($html);
        $this->assertStringEndsWith('</script>', $out);
        $this->assertStringContainsString('<\/script>', $out); // sentinel preserved via placeholder
    }

    public function testTemplateLiteralNestedWithFakeClose(): void
    {
        $html = '<script>const t = `a ${ `b ${ "x </script> y" }` }`;</script>';
        $out = $this->runMinify($html);
        $this->assertStringEndsWith('</script>', $out);
        $this->assertStringContainsString('<\/script>', $out);
    }

    public function testTemplateLiteralDeepNesting(): void
    {
        $html = '<script>const t = `L1 ${ `L2 ${ `L3 ${ "</script>" }` }` }`;</script>';
        $out = $this->runMinify($html);
        $this->assertStringEndsWith('</script>', $out);
        $this->assertStringContainsString('<\/script>', $out);
    }

    public function testCdataWithFakeClose(): void
    {
        $html = '<script><![CDATA[ const str = "</script>" ; ]]></script>';
        $out = $this->runMinify($html);
        $this->assertStringEndsWith('</script>', $out);
        $this->assertStringContainsString('<\/script>', $out);
    }

    public function testClosingTagCaseAndSpacingVariants(): void
    {
        $html = '<script>const s="x";</SCRIPT   >';
        $out = $this->runMinify($html);
        $this->assertSame('<script>const s="x";</SCRIPT   >', $out);
    }
}
