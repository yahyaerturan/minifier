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
use YahyaErturan\Minifier\JsMinifier;
use YahyaErturan\Minifier\Options;

final class JsMinifierCommentsOffTest extends TestCase
{
    public function testLineCommentsArePreservedWhenDisabled(): void
    {
        $js = "// keep me\nconst x = 1; // and me";
        $min = new JsMinifier(new Options(removeJsComments: false));
        $out = $min->minify($js);

        // Comments themselves must survive, including the leading `//`.
        $this->assertStringContainsString('// keep me', $out);
        $this->assertStringContainsString('// and me', $out);

        // Code content should remain equivalent; we don't assert exact spacing.
        $this->assertMatchesRegularExpression('~const\s+x\s*=\s*1;~', $out);
    }
}
