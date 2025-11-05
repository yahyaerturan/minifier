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

final class JsMinifierLicenseTest extends TestCase
{
    public function testBangLicenseIsPreservedVerbatim(): void
    {
        $src = "/*! My Library v1.2.3 | MIT */\nconst a = 1 ;";
        $min = new JsMinifier(new Options());
        $out = $min->minify($src);

        $this->assertStringContainsString('/*! My Library v1.2.3 | MIT */', $out);
        $this->assertStringContainsString('const a=1;', $out);
    }

    public function testAtLicenseIsPreservedVerbatim(): void
    {
        $src = "/* @license Apache-2.0 */\nfunction x(){ return 1 ; }";
        $min = new JsMinifier(new Options());
        $out = $min->minify($src);

        $this->assertStringContainsString('/* @license Apache-2.0 */', $out);
        $this->assertStringContainsString('function x(){return 1;}', $out);
    }

    public function testRemovedCommentWithSentinelEmitsPlaceholder(): void
    {
        $src = '/* just info: <\\/script> */ var x = 1;';
        $min = new JsMinifier(new Options(removeJsComments: true, preserveImportantJsComments: false));
        $out = $min->minify($src);

        $this->assertStringContainsString('/* <\\/script> */', $out);
        $this->assertStringContainsString('var x=1;', $out);
    }
}
