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

final class HtmlMinifierTest extends TestCase
{
    private function loadFixture(string $name): string
    {
        return file_get_contents(__DIR__.'/fixtures/'.$name);
    }

    public function testBasicMinificationPreservesTemplatesAndASI(): void
    {
        $min = new HtmlMinifier(new Options());
        $input = $this->loadFixture('sample-basic.html');
        $out = $min->minify($input);

        // templates intact
        $this->assertStringContainsString('Sample {{ title }}', $out);
        $this->assertStringContainsString('Hello {{ name }} !', $out);

        // CSS compacted
        $this->assertStringContainsString(':root{--gap: 16px}.box{margin:calc(var(--gap) + 2px);color:#333}', $out);
        // inline style compacted
        $this->assertStringContainsString('style="padding:8px 10px;color:red"', $out);

        // important HTML comment kept
        $this->assertStringContainsString('<!--! keep: important banner marker -->', $out);

        // literal \\n sequence preserved in attribute
        $this->assertStringContainsString('return \\\\n { ok: true }', $out);
    }

    public function testTemplateScriptLeftUntouched(): void
    {
        $min = new HtmlMinifier(new Options());
        $input = $this->loadFixture('sample-template.html');
        $out = $min->minify($input);
        // mustache sections preserved
        $this->assertStringContainsString('{{#if user}}', $out);
        $this->assertStringContainsString('{{ nested.mustache }}', $out);
    }

    public function testScriptStyleBlocksAndJson(): void
    {
        $min = new HtmlMinifier(new Options());
        $input = $this->loadFixture('sample-script-style.html');
        $out = $min->minify($input);

        // CSS license preserved, whitespace reduced
        $this->assertStringContainsString('/*! keep license */', $out);
        $this->assertStringContainsString('.a{color:#000}.b{font-weight:bold}', $out);

        // JSON compacted
        $this->assertStringContainsString('"@context":"https://schema.org","@type":"Thing","name":"X"', $out);
    }
}
