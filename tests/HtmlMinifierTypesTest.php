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

final class HtmlMinifierTypesTest extends TestCase
{
    public function testNgTemplateIsOpaque(): void
    {
        $html = '<script type="text/ng-template"><div>  keep   spaces </div></script>';
        $min = new HtmlMinifier(new Options());
        $out = $min->minify($html);

        // not minified (no whitespace collapse in body)
        $this->assertStringContainsString('<div>  keep   spaces </div>', $out);
    }

    public function testModuleUnquotedIsMinified(): void
    {
        $html = '<script type=module>const x = 1 + 2 ;</script>';
        $min = new HtmlMinifier(new Options());
        $out = $min->minify($html);

        $this->assertStringContainsString('<script type=module>const x=1+2;</script>', $out);
    }

    public function testUnquotedDataMinifyOffIsRespectedAndStripped(): void
    {
        $html = '<script data-minify=off>/* keep */ const s = "</script>";</script>';
        $min = new HtmlMinifier(new Options());
        $out = $min->minify($html);

        // attribute stripped
        $this->assertStringNotContainsString('data-minify=off', $out);
        // JS not minified but sentinel still applied
        $this->assertStringContainsString('/* keep */ const s = "<\\/script>";', $out);
    }
}
