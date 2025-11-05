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
 * Conservative ES2015+ aware JavaScript minifier (byte-oriented).
 * Strips comments, collapses whitespace conservatively, preserves strings,
 * template literals and regex literals. Not a full parser.
 */
final class JsMinifier
{
    public function __construct(private readonly Options $options = new Options())
    {
    }

    public function minify(string $js, bool $isAttribute = false): string
    {
        $len = \strlen($js);
        $out = '';
        $i = 0;
        $state = 'code'; // code|string:'|string:"|template|regex|line-comment|block-comment
        $prevNonWs = '';
        $keepBlock = false; // for /*! ... */

        $emit = static function (string $s) use (&$out, &$prevNonWs): void {
            $out .= $s;
            $t = rtrim($s);
            if ('' !== $t) {
                $c = substr($t, -1);
                if ("\r" !== $c && "\n" !== $c && "\t" !== $c && ' ' !== $c) {
                    $prevNonWs = $c;
                }
            }
        };

        $isRegexAllowedAfter = static function (string $prev): bool {
            if ('' === $prev) {
                return true;
            }
            if (strpbrk($prev, "({[;,=:+!*?&|^~<>)}\n")) {
                return true;
            }

            return false;
        };

        $peekNonWs = static function (string $src, int $pos, int $len): string {
            while ($pos < $len) {
                $c = $src[$pos];
                if ("\r" === $c || "\n" === $c || "\t" === $c || ' ' === $c) {
                    ++$pos;
                    continue;
                }

                return $c;
            }

            return '';
        };

        // Tracking buffers for comment scanning (to detect <\/script>)
        $commentBuf = '';
        $commentHasSentinel = false;

        $trackSentinel = static function (string &$buf, string $ch) use (&$commentHasSentinel): void {
            if ($commentHasSentinel) {
                $buf .= $ch;
                if (\strlen($buf) > 48) {
                    $buf = substr($buf, -48);
                }

                return;
            }
            $buf .= $ch;
            if (\strlen($buf) > 48) {
                $buf = substr($buf, -48);
            }
            if (false !== stripos($buf, '<\\/script>')) {
                $commentHasSentinel = true;
            }
        };

        $emitSentinelPlaceholder = function () use (&$emit): void {
            // Minimal valid JS comment carrying the escaped closing tag.
            $emit('/* <\/script> */');
        };

        // Track start of block comments to preserve full text when needed
        $blockStart = -1;

        while ($i < $len) {
            $ch = $js[$i];

            if ('code' === $state) {
                // comments or regex
                if ('/' === $ch && $i + 1 < $len) {
                    $n = $js[$i + 1];
                    if ('/' === $n) {
                        // enter line comment
                        $i += 2;
                        $state = 'line-comment';
                        if (!$this->options->removeJsComments) {
                            $emit('//');
                        }
                        $commentBuf = '';
                        $commentHasSentinel = false;
                        continue;
                    }
                    if ('*' === $n) {
                        // enter block comment
                        $keepBlock = ($i + 2 < $len && '!' === $js[$i + 2] && $this->options->preserveImportantJsComments);
                        $blockStart = $i; // points at '/'
                        $i += 2;
                        $state = 'block-comment';
                        $commentBuf = '';
                        $commentHasSentinel = false;
                        continue;
                    }
                    if ($isRegexAllowedAfter($prevNonWs)) {
                        $emit('/');
                        ++$i;
                        $state = 'regex';
                        continue;
                    }
                }

                // strings
                if ('"' === $ch || "'" === $ch) {
                    $emit($ch);
                    ++$i;
                    $state = 'string:'.$ch;
                    continue;
                }

                // template literal (pass-through)
                if ('`' === $ch) {
                    $emit('`');
                    ++$i;
                    $state = 'template';
                    continue;
                }

                // whitespace
                if ("\r" === $ch || "\n" === $ch || "\t" === $ch || ' ' === $ch) {
                    $prev = $prevNonWs;
                    $next = $peekNonWs($js, $i + 1, $len);
                    $needs = ('' !== $prev && '' !== $next && preg_match('/[A-Za-z0-9_\$]/', $prev) && preg_match('/[A-Za-z0-9_\$]/', $next));
                    if ($needs) {
                        $emit(' ');
                    }
                    while ($i < $len) {
                        $c2 = $js[$i];
                        if ("\r" === $c2 || "\n" === $c2 || "\t" === $c2 || ' ' === $c2) {
                            ++$i;
                        } else {
                            break;
                        }
                    }
                    continue;
                }

                $emit($ch);
                ++$i;
                continue;
            }

            if ('line-comment' === $state) {
                if ("\n" === $ch) {
                    if ($this->options->removeJsComments) {
                        if ($this->options->retainScriptSentinel && $commentHasSentinel) {
                            $emitSentinelPlaceholder();
                        }
                    } else {
                        $emit("\n");
                    }
                    ++$i;
                    $state = 'code';
                    $commentBuf = '';
                    $commentHasSentinel = false;
                    continue;
                }

                if (!$this->options->removeJsComments) {
                    $emit($ch);
                } else {
                    // just track
                    $trackSentinel($commentBuf, $ch);
                }

                ++$i;
                continue;
            }

            if ('block-comment' === $state) {
                // Update tracking for sentinel and scan to end
                if ($i < $len) {
                    $trackSentinel($commentBuf, $ch);
                }

                if ('*' === $ch && $i + 1 < $len && '/' === $js[$i + 1]) {
                    $end = $i + 2; // index just after */
                    // Full original comment text:
                    $commentRaw = substr($js, $blockStart, $end - $blockStart);
                    $hasLicenseMarker = false !== stripos($commentRaw, '@license') || false !== stripos($commentRaw, '@preserve');

                    // Advance past the */
                    $i = $end;

                    if (!$this->options->removeJsComments || $keepBlock || $hasLicenseMarker) {
                        // Preserve comment verbatim
                        $emit($commentRaw);
                    } else {
                        // Comments removed: emit sentinel placeholder if needed
                        if ($this->options->retainScriptSentinel && ($commentHasSentinel || false !== stripos($commentRaw, '<\\/script>'))) {
                            $emitSentinelPlaceholder();
                        }
                    }

                    $keepBlock = false;
                    $commentBuf = '';
                    $commentHasSentinel = false;
                    $blockStart = -1;
                    $state = 'code';
                    continue;
                }

                ++$i;
                continue;
            }

            if ('regex' === $state) {
                $escaped = false;
                while ($i < $len) {
                    $c = $js[$i];
                    if ('\\' === $c && !$escaped) {
                        $escaped = true;
                        $emit('\\');
                        ++$i;
                        if ($i < $len) {
                            $emit($js[$i++]);
                        }
                        continue;
                    }
                    if ('/' === $c && !$escaped) {
                        $emit('/');
                        ++$i;
                        // flags
                        while ($i < $len && preg_match('/[a-z]/i', $js[$i])) {
                            $emit($js[$i++]);
                        }
                        $state = 'code';
                        break;
                    }
                    if (!$escaped && "\n" === $c) {
                        $state = 'code';
                        break;
                    }
                    $escaped = false;
                    $emit($c);
                    ++$i;
                }
                continue;
            }

            if ("string:'" === $state || 'string:"' === $state) {
                $quote = ("string:'" === $state) ? "'" : '"';
                if ('\\' === $ch) {
                    $emit('\\');
                    ++$i;
                    if ($i < $len) {
                        $emit($js[$i++]);
                    }
                    continue;
                }
                $emit($ch);
                ++$i;
                if ($ch === $quote) {
                    $state = 'code';
                }
                continue;
            }

            if ('template' === $state) {
                if ('\\' === $ch) {
                    $emit('\\');
                    ++$i;
                    if ($i < $len) {
                        $emit($js[$i++]);
                    }
                    continue;
                }
                if ('`' === $ch) {
                    $emit('`');
                    ++$i;
                    $state = 'code';
                    continue;
                }
                $emit($ch);
                ++$i;
                continue;
            }
        }

        return $out;
    }
}
