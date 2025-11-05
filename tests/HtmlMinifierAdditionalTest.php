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

final class HtmlMinifierAdditionalTest extends TestCase
{
    private function load(string $name): string
    {
        return file_get_contents(__DIR__.'/fixtures/'.$name);
    }

    public function testMultipleScriptSiblingsArePreserved(): void
    {
        $min = new HtmlMinifier(new Options());
        $out = $min->minify($this->load('sample-multi-scripts.html'));
        $this->assertStringContainsString('<script>var a=1;</script>', $out);
        $this->assertStringContainsString('<script>var b=2;</script>', $out);
    }

    public function testNonAsciiTextSurvives(): void
    {
        $min = new HtmlMinifier(new Options());
        $out = $min->minify($this->load('sample-non-ascii.html'));
        $this->assertStringContainsString('İstanbul', $out);
        $this->assertStringContainsString('漢字', $out);
    }
}
