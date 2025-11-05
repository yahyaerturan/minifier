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

namespace YahyaErturan\Minifier;

/**
 * Conservative CSS minifier aware of comments, strings, custom properties, and calc().
 * Byte-based scanning (ASCII tokens).
 */
final class CssMinifier
{
    public function __construct(private readonly Options $options = new Options())
    {
    }

    public function minify(string $css): string
    {
        $len = \strlen($css);
        $i = 0;
        $out = '';
        $state = 'code'; // code|string:'|string:"'

        $emit = static function (string $s) use (&$out): void { $out .= $s; };

        while ($i < $len) {
            $ch = $css[$i];

            if ('code' === $state) {
                // comments
                if ('/' === $ch && $i + 1 < $len && '*' === $css[$i + 1]) {
                    $start = $i;
                    $i += 2;
                    $important = ($i < $len && '!' === $css[$i]);
                    while ($i < $len) {
                        if ('*' === $css[$i] && $i + 1 < $len && '/' === $css[$i + 1]) {
                            $i += 2;
                            break;
                        }
                        ++$i;
                    }
                    if (!$this->options->removeCssComments || ($this->options->preserveImportantCssComments && $important)) {
                        $emit(substr($css, $start, $i - $start));
                    }
                    continue;
                }

                // strings
                if ('"' === $ch || "'" === $ch) {
                    $emit($ch);
                    ++$i;
                    $state = 'string:'.$ch;
                    continue;
                }

                // whitespace
                if ("\r" === $ch || "\n" === $ch || "\t" === $ch || ' ' === $ch) {
                    $prev = '' !== $out ? substr($out, -1) : '';
                    $next = $this->peekNonWs($css, $i + 1);

                    $need = ('' !== $prev && '' !== $next && $this->needsSpace($prev, $next));

                    // Keep one space after a custom property colon: `--foo: 1px`
                    if (!$need && ':' === $prev && preg_match('/--[A-Za-z0-9_-]*:$/', $out)) {
                        $need = true;
                    }

                    if ($need) {
                        $emit(' ');
                    }
                    while ($i < $len && ("\r" === $css[$i] || "\n" === $css[$i] || "\t" === $css[$i] || ' ' === $css[$i])) {
                        ++$i;
                    }
                    continue;
                }

                // trim before punctuation
                if (str_contains(':;,{>}~)=/(', $ch)) {
                    $out = rtrim($out);
                    $emit($ch);
                    ++$i;
                    continue;
                }

                // default
                $emit($ch);
                ++$i;
                continue;
            }

            // strings
            if ('string:"' === $state) {
                ++$i;
                if ('\\' === $ch) {
                    $emit('\\');
                    if ($i < $len) {
                        $emit($css[$i++]);
                    }
                    continue;
                }
                $emit($ch);
                if ('"' === $ch) {
                    $state = 'code';
                }
                continue;
            }

            if ("string:'" === $state) {
                ++$i;
                if ('\\' === $ch) {
                    $emit('\\');
                    if ($i < $len) {
                        $emit($css[$i++]);
                    }
                    continue;
                }
                $emit($ch);
                if ("'" === $ch) {
                    $state = 'code';
                }
                continue;
            }
        }

        // Drop final ; before }
        $out = preg_replace('/;\\s*}/', '}', $out);

        return $out;
    }

    private function peekNonWs(string $s, int $pos): string
    {
        $len = \strlen($s);
        while ($pos < $len) {
            $c = $s[$pos];
            if ("\r" === $c || "\n" === $c || "\t" === $c || ' ' === $c) {
                ++$pos;
                continue;
            }

            return $c;
        }

        return '';
    }

    private function needsSpace(string $prev, string $next): bool
    {
        // Space around + / - as arithmetic (e.g., calc()).
        // Avoid when '-' starts an identifier.
        if ('+' === $next || '-' === $next) {
            if ('-' === $next && ('{' === $prev || ';' === $prev || ':' === $prev || '(' === $prev)) {
                return false; // e.g. "{ --gap" or ": --foo"
            }

            return $this->isValueChar($prev);
        }
        if ('+' === $prev || '-' === $prev) {
            return $this->isValueChar($next);
        }

        // generic: collapse runs between ident-like tokens
        $isIdentPrev = ctype_alnum($prev) || '_' === $prev || '-' === $prev;
        $isIdentNext = ctype_alnum($next) || '_' === $next || '-' === $next;

        return $isIdentPrev && $isIdentNext;
    }

    private function isValueChar(string $c): bool
    {
        // "value-ish" characters typically around +/- in calc.
        return ctype_alnum($c) || ')' === $c || '%' === $c || '.' === $c;
    }
}
