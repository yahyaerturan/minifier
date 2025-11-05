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

final class TemplateProtector
{
    private array $map = [];
    private string $prefix;

    public function __construct(private readonly Options $options)
    {
        // ASCII-only sentinel to avoid multibyte/byte indexing issues elsewhere.
        $this->prefix = '__TPL__'.bin2hex(random_bytes(6)).'__';
    }

    public function protect(string $input): string
    {
        $this->map = [];
        $out = $input;

        // Protect longest openers first so {{{ }}} beats {{ }}
        $delims = $this->options->templateDelimiters;
        usort($delims, static fn (array $a, array $b): int => \strlen($b[0]) <=> \strlen($a[0]));

        foreach ($delims as [$open, $close]) {
            if ($open === $close) {
                continue;
            }
            $pattern = '/'.preg_quote($open, '/').'.*?'.preg_quote($close, '/').'/su';
            $out = preg_replace_callback($pattern, function (array $m) {
                $token = $this->prefix.\count($this->map).$this->prefix;
                $this->map[$token] = $m[0];

                return $token;
            }, $out);
        }

        return $out;
    }

    public function restore(string $input): string
    {
        if ([] === $this->map) {
            return $input;
        }

        return strtr($input, $this->map);
    }
}
