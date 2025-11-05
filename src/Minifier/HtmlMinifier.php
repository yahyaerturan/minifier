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

final class HtmlMinifier
{
    private readonly Options $options;
    private TemplateProtector $protector;
    private JsMinifier $js;
    private CssMinifier $css;

    public function __construct(?Options $options = null)
    {
        $this->options = $options ?? new Options();
        $this->protector = new TemplateProtector($this->options);
        $this->js = new JsMinifier($this->options);
        $this->css = new CssMinifier($this->options);
    }

    public function minify(string $html): string
    {
        // 0) Apply ignore directives early; they produce opaque placeholders we restore at the very end.
        $ignoreHolders = [];
        if ($this->options->enableIgnoreDirectives) {
            [$html, $ignoreHolders] = $this->applyIgnoreDirectives($html);
        }

        // 1) Protect templating regions ({{ }}, etc.)
        $html = $this->protector->protect($html);

        // 2) HTML comments (conditionally preserve)
        if ($this->options->removeHtmlComments) {
            $html = preg_replace_callback(
                '/<!--([\s\S]*?)-->/u',
                function (array $m): string {
                    $body = $m[1];

                    // Keep conditional comments if requested
                    if ($this->options->preserveConditionalComments
                        && 1 === preg_match('/^\s*\[if [^\]]+\]>.*?<\!\[endif\]\s*$/si', $body)
                    ) {
                        return $m[0];
                    }

                    // Keep bang/marked comments if requested
                    $bodyTrim = ltrim($body);
                    $isBang = str_starts_with($bodyTrim, '!');
                    $isMarked = str_contains($body, '@license') || str_contains($body, '@preserve');

                    if (($this->options->preserveBangHtmlComments && $isBang) || $isMarked) {
                        return $m[0];
                    }

                    return '';
                },
                $html
            );
        }

        // 3) <script>/<style> blocks
        $html = $this->processScriptAndStyleBlocks($html);

        // 4) Minify inline style="" attributes
        $html = preg_replace_callback('/(<[^>]+>)/su', function ($m) {
            $tag = $m[1];

            if ($this->options->minifyInlineCss) {
                $tag = preg_replace_callback('/\sstyle\s*=\s*("|\')(.*?)\1/su', function ($mm) {
                    $q = $mm[1];
                    $css = $mm[2];
                    $min = $this->css->minify($css);
                    $min = rtrim($min, ';');

                    return ' style='.$q.$min.$q;
                }, $tag);
            }

            return $tag;
        }, $html);

        // 5) Collapse whitespace outside pre/code/textarea/script/style (text nodes only)
        if ($this->options->collapseHtmlWhitespace) {
            $html = $this->collapseWhitespaceOutsidePres($html);
        }

        // 6) Restore protected regions
        $html = $this->protector->restore($html);

        // 7) Restore ignored regions (raw). Control comments are not put back.
        if ($ignoreHolders) {
            $html = strtr($html, $ignoreHolders);
        }

        return $html;
    }

    private function processScriptAndStyleBlocks(string $html): string
    {
        // ---- <script> blocks (robust close-finder) ----
        $out = '';
        $i = 0;
        $len = \strlen($html);

        while ($i < $len) {
            $pos = stripos($html, '<script', $i);
            if (false === $pos) {
                $out .= substr($html, $i);
                break;
            }

            // copy leading chunk
            $out .= substr($html, $i, $pos - $i);

            // end of opening tag (skip '>' inside quoted attributes)
            $gt = $this->findTagEnd($html, $pos + 7); // after '<script'
            if ($gt < 0) {
                $out .= substr($html, $pos);
                break;
            }

            $attrs = substr($html, $pos + 7, $gt - ($pos + 7)); // may start with space
            $contentStart = $gt + 1;

            // real closing </script> (ignore matches inside strings/comments/templates/CDATA)
            $closeStart = $this->findScriptClose($html, $contentStart);
            if ($closeStart < 0) {
                $out .= substr($html, $pos);
                break;
            }

            $closeEnd = strpos($html, '>', $closeStart);
            if (false === $closeEnd) {
                $out .= substr($html, $pos);
                break;
            }

            $rawContent = substr($html, $contentStart, $closeStart - $contentStart);
            $closeTag = substr($html, $closeStart, $closeEnd - $closeStart + 1);

            // Per-tag ignore attribute (quoted or unquoted)
            $control = $this->extractAttr($attrs, $this->options->ignoreAttrName);
            if (null !== $control) {
                // Strip the attribute itself from the output (so users don’t leak build hints)
                $attrs = preg_replace(
                    '/\s+'.preg_quote($this->options->ignoreAttrName, '/').'\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/iu',
                    '',
                    $attrs
                );
            }

            // type/module checks
            $type = $this->extractAttr($attrs, 'type') ?? '';
            $isModule = 0 === strcasecmp($type, 'module');
            $isJson = (bool) preg_match('/application\/(?:ld\+)?json/i', $type);
            $isTemplate = (bool) preg_match(
                '/^(?:text\/(?:x-)?(?:template|handlebars|ng-template)|application\/x-tmpl)$/i',
                $type
            );
            $isJsMime = ('' === $type)
                || $isModule
                || (bool) preg_match('/^(?:text|application)\/(?:javascript|ecmascript|x-javascript)$/i', $type);

            // Start with a defensive pre-escape (unless raw control says otherwise)
            $processed = ('raw' === $control) ? $rawContent : $this->escapeScriptEnd($rawContent);

            if ('off' === $control) {
                // Do nothing else, but keep sentinel escape for safety (already applied).
            } elseif ('raw' === $control) {
                // Absolutely nothing: raw passthrough.
            } elseif (!$isTemplate) {
                if ($isJson) {
                    $processed = $this->options->minifyJsonScripts ? $this->minifyJsonSafely($processed) : $processed;
                } elseif ($isJsMime && $this->options->minifyInlineJs) {
                    $processed = $this->js->minify($processed);
                }
                // Post-escape in case minifier reintroduced sentinel text in strings
                $processed = $this->escapeScriptEnd($processed);
            }

            $out .= '<script'.$attrs.'>'.$processed.$closeTag;
            $i = $closeEnd + 1;
        }

        $html = $out;

        // ---- <style> blocks ----
        $html = preg_replace_callback(
            '/<style\b([^>]*)>([\s\S]*?)<\/style>/iu',
            function (array $m) {
                $attrs = $m[1];
                $css = $m[2];

                $control = $this->extractAttr($attrs, $this->options->ignoreAttrName);
                if (null !== $control) {
                    // Strip the attribute so we don’t leak build hints
                    $attrs = preg_replace(
                        '/\s+'.preg_quote($this->options->ignoreAttrName, '/').'\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/iu',
                        '',
                        $attrs
                    );
                }

                if ('raw' === $control) {
                    return '<style'.$attrs.'>'.$css.'</style>';
                }

                if ('off' === $control || !$this->options->minifyInlineCss) {
                    return '<style'.$attrs.'>'.$css.'</style>';
                }

                $min = $this->css->minify($css);

                return '<style'.$attrs.'>'.$min.'</style>';
            },
            $html
        );

        return $html;
    }

    /**
     * Process ignore directives:
     *   <!-- minify:off --> ... <!-- minify:on -->
     *   <!-- minify:ignore-next --> <script>…</script> / <style>…</style>
     * Returns [$htmlWithPlaceholders, $holdersMap].
     */
    private function applyIgnoreDirectives(string $html): array
    {
        $holders = [];
        $idx = 0;

        $open = preg_quote($this->options->ignoreOpenComment, '/');
        $close = preg_quote($this->options->ignoreCloseComment, '/');
        $next = preg_quote($this->options->ignoreNextComment, '/');

        // Pair scope
        $html = preg_replace_callback(
            '/<!--\s*'.$open.'\s*-->([\s\S]*?)<!--\s*'.$close.'\s*-->/iu',
            function (array $m) use (&$holders, &$idx) {
                $token = 'IGN__'.($idx++).'__END';
                $holders[$token] = $m[1];

                return $token;
            },
            $html
        );

        // One-shot next <script>
        $html = preg_replace_callback(
            '/<!--\s*'.$next.'\s*-->\s*(<script\b[^>]*>[\s\S]*?<\/script>)/iu',
            function (array $m) use (&$holders, &$idx) {
                $token = 'IGN__'.($idx++).'__END';
                $holders[$token] = $m[1];

                return $token;
            },
            $html
        );

        // One-shot next <style>
        $html = preg_replace_callback(
            '/<!--\s*'.$next.'\s*-->\s*(<style\b[^>]*>[\s\S]*?<\/style>)/iu',
            function (array $m) use (&$holders, &$idx) {
                $token = 'IGN__'.($idx++).'__END';
                $holders[$token] = $m[1];

                return $token;
            },
            $html
        );

        return [$html, $holders];
    }

    // ---------- helpers ----------

    private function findTagEnd(string $html, int $from): int
    {
        $len = \strlen($html);
        $i = $from;
        $in = null; // "'" or '"'
        while ($i < $len) {
            $ch = $html[$i];
            if (null !== $in) {
                if ('\\' === $ch) {
                    $i += 2;
                    continue;
                }
                if ($ch === $in) {
                    $in = null;
                }
                ++$i;
                continue;
            }
            if ('"' === $ch || "'" === $ch) {
                $in = $ch;
                ++$i;
                continue;
            }
            if ('>' === $ch) {
                return $i;
            }
            ++$i;
        }

        return -1;
    }

    private function escapeScriptEnd(string $s): string
    {
        $out = '';
        $i = 0;
        $len = \strlen($s);

        while (true) {
            $pos = stripos($s, '</script', $i);
            if (false === $pos) {
                $out .= substr($s, $i);
                break;
            }

            $orig = substr($s, $pos + 2, 6); // "script" part with original case
            $out .= substr($s, $i, $pos - $i).'<\/'.$orig;
            $i = $pos + 8; // length of '</script'
        }

        return $out;
    }

    private function extractAttr(string $attrs, string $name): ?string
    {
        if (1 === preg_match(
            '/\b'.preg_quote($name, '/').'\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/iu',
            $attrs,
            $mm
        )) {
            return '' !== $mm[1] ? $mm[1] : ('' !== $mm[2] ? $mm[2] : ('' !== $mm[3] ? $mm[3] : null));
        }

        return null;
    }

    private function minifyJsonSafely(string $json): string
    {
        $t = trim($json);

        try {
            $decoded = json_decode($t, true, 512, \JSON_THROW_ON_ERROR);
            $encoded = json_encode($decoded, \JSON_UNESCAPED_SLASHES);

            return $this->escapeScriptEnd($encoded);
        } catch (\Throwable) {
            // Conservative whitespace collapse outside strings
            $out = '';
            $inStr = false;
            $quote = '"';
            $i = 0;
            $len = \strlen($t);
            while ($i < $len) {
                $ch = $t[$i];
                if ($inStr) {
                    $out .= $ch;
                    if ('\\' === $ch && $i + 1 < $len) {
                        $out .= $t[++$i];
                    } elseif ($ch === $quote) {
                        $inStr = false;
                    }
                    ++$i;
                    continue;
                }
                if ('"' === $ch || "'" === $ch) {
                    $inStr = true;
                    $quote = $ch;
                    $out .= $ch;
                    ++$i;
                    continue;
                }
                if ("\r" === $ch || "\n" === $ch || "\t" === $ch || ' ' === $ch) {
                    ++$i;
                    continue;
                }
                $out .= $ch;
                ++$i;
            }

            return $this->escapeScriptEnd($out);
        }
    }

    private function collapseWhitespaceOutsidePres(string $html): string
    {
        // Temporarily extract blocks we must not touch
        $holders = [];
        $idx = 0;
        $html = preg_replace_callback(
            '/<(pre|code|textarea|script|style)(\b[^>]*)>([\s\S]*?)<\/\1>/iu',
            function ($m) use (&$holders, &$idx) {
                $token = 'HOLD__'.$idx++.'__END';
                $holders[$token] = $m[0];

                return $token;
            },
            $html
        );

        // Split into tags and text; collapse whitespace only in text parts
        $parts = preg_split('/(<[^>]+>)/s', $html, -1, \PREG_SPLIT_DELIM_CAPTURE);
        if (false === $parts) {
            return $html; // fallback
        }

        $res = '';
        $n = \count($parts);
        for ($k = 0; $k < $n; ++$k) {
            $part = $parts[$k];
            if ('' === $part) {
                continue;
            }
            if ('<' === $part[0]) {
                $res .= $part;
            } else {
                // Collapse runs in text nodes to a single space
                $res .= preg_replace('/\s{2,}/u', ' ', $part);
            }
        }

        // IMPORTANT: do NOT strip all inter-tag whitespace; visible spaces may be significant.

        // Restore protected blocks
        if ($holders) {
            $res = strtr($res, $holders);
        }

        return $res;
    }

    private function findScriptClose(string $html, int $from): int
    {
        $len = \strlen($html);
        $i = $from;

        while ($i < $len) {
            $ch = $html[$i];

            // comments
            if ('/' === $ch && $i + 1 < $len) {
                $n = $html[$i + 1];
                if ('/' === $n) {
                    $i += 2;
                    $this->skipLine($html, $i);
                    continue;
                }
                if ('*' === $n) {
                    $i += 2;
                    $this->skipBlockComment($html, $i);
                    continue;
                }
            }

            // quoted strings
            if ('"' === $ch || "'" === $ch) {
                $this->skipQuotedString($html, $i, $ch);
                continue;
            }

            // template literals
            if ('`' === $ch) {
                $this->skipTemplateLiteral($html, $i);
                continue;
            }

            // CDATA
            if ('<' === $ch && $i + 9 <= $len && 0 === strncmp(substr($html, $i, 9), '<![CDATA[', 9)) {
                $this->skipCdata($html, $i);
                continue;
            }

            // candidate </script>
            if ('<' === $ch && $i + 8 <= $len && '/' === $html[$i + 1]) {
                $kw = substr($html, $i + 2, 6);
                if (6 === \strlen($kw) && 0 === strcasecmp($kw, 'script')) {
                    $j = $i + 8; // after "</script"
                    while ($j < $len) {
                        $c = $html[$j];
                        if (' ' === $c || "\t" === $c || "\n" === $c || "\r" === $c) {
                            ++$j;
                            continue;
                        }
                        break;
                    }
                    if ($j < $len && '>' === $html[$j]) {
                        return $i;
                    }
                }
            }

            ++$i;
        }

        return -1;
    }

    private function skipQuotedString(string $html, int &$i, string $quote): void
    {
        $len = \strlen($html);
        ++$i; // skip opening
        while ($i < $len) {
            $ch = $html[$i];
            if ('\\' === $ch) {
                $i += 2;
                continue;
            }
            if ($ch === $quote) {
                ++$i;

                return;
            }
            ++$i;
        }
    }

    private function skipLine(string $html, int &$i): void
    {
        $len = \strlen($html);
        while ($i < $len) {
            if ("\n" === $html[$i]) {
                ++$i;

                return;
            }
            ++$i;
        }
    }

    private function skipBlockComment(string $html, int &$i): void
    {
        $len = \strlen($html);
        while ($i + 1 < $len) {
            if ('*' === $html[$i] && '/' === $html[$i + 1]) {
                $i += 2;

                return;
            }
            ++$i;
        }
        $i = $len;
    }

    private function skipCdata(string $html, int &$i): void
    {
        $end = strpos($html, ']]>', $i + 9);
        if (false === $end) {
            $i = \strlen($html);

            return;
        }
        $i = $end + 3;
    }

    private function skipTemplateLiteral(string $html, int &$i): void
    {
        $len = \strlen($html);
        ++$i; // skip initial backtick
        while ($i < $len) {
            $ch = $html[$i];
            if ('\\' === $ch) {
                $i += 2;
                continue;
            }
            if ('`' === $ch) {
                ++$i;

                return;
            }
            if ('$' === $ch && $i + 1 < $len && '{' === $html[$i + 1]) {
                $i += 2;
                $this->skipTemplateExpression($html, $i);
                continue;
            }
            ++$i;
        }
    }

    private function skipTemplateExpression(string $html, int &$i): void
    {
        $len = \strlen($html);
        $depth = 1; // we enter after "${"

        while ($i < $len && $depth > 0) {
            $ch = $html[$i];

            if ('/' === $ch && $i + 1 < $len) {
                $n = $html[$i + 1];
                if ('/' === $n) {
                    $i += 2;
                    $this->skipLine($html, $i);
                    continue;
                }
                if ('*' === $n) {
                    $i += 2;
                    $this->skipBlockComment($html, $i);
                    continue;
                }
            }

            if ('"' === $ch || "'" === $ch) {
                $this->skipQuotedString($html, $i, $ch);
                continue;
            }
            if ('`' === $ch) {
                $this->skipTemplateLiteral($html, $i);
                continue;
            }
            if ('<' === $ch && $i + 9 <= $len && 0 === strncmp(substr($html, $i, 9), '<![CDATA[', 9)) {
                $this->skipCdata($html, $i);
                continue;
            }

            if ('{' === $ch) {
                ++$depth;
                ++$i;
                continue;
            }
            if ('}' === $ch) {
                --$depth;
                ++$i;
                continue;
            }

            ++$i;
        }
    }
}
