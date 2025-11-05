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

final class HtmlWhitespaceSafetyTest extends TestCase
{
    public function testInlineElementSpaceIsPreserved(): void
    {
        $html = '<span>a</span> <span>b</span>';
        $min = new HtmlMinifier(new Options());
        $out = $min->minify($html);

        // There must still be a visible space between the spans.
        $this->assertStringContainsString('</span> <span>', $out);
    }
}
