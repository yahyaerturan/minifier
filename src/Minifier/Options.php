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

final class Options
{
    public function __construct(
        // HTML controls
        public bool $collapseHtmlWhitespace = true,
        public bool $removeHtmlComments = true,
        public bool $preserveBangHtmlComments = true,        // <!--! ... --> kept
        public bool $preserveConditionalComments = true,     // <!--[if IE]> ... <![endif]-->

        // Inline assets
        public bool $minifyInlineCss = true,
        public bool $minifyInlineJs = true,                  // for <script> contents

        // JS
        public bool $removeJsComments = true,
        public bool $preserveImportantJsComments = true,     // /*! ... */ or @license/@preserve
        public bool $retainScriptSentinel = true,            // keep /* <\/script> */ when comments had </script>

        // CSS
        public bool $removeCssComments = true,
        public bool $preserveImportantCssComments = true,    // /*! ... */

        // JSON scripts
        public bool $minifyJsonScripts = true,               // application/ld+json etc.

        // Template tokens
        public array $templateDelimiters = [
            ['{{{', '}}}'],
            ['{{',  '}}'],
            ['{%',  '%}'],
            ['{#',  '#}'],
            ['[[',  ']]'],
        ],

        // Ignore directives (new)
        public bool $enableIgnoreDirectives = true,
        public string $ignoreOpenComment = 'minify:off',         // <!-- minify:off -->
        public string $ignoreCloseComment = 'minify:on',          // <!-- minify:on -->
        public string $ignoreNextComment = 'minify:ignore-next', // <!-- minify:ignore-next -->
        public string $ignoreAttrName = 'data-minify',        // data-minify="off|raw"
    ) {
    }
}
