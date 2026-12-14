<?php

namespace App\Services\Security;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

class HtmlSanitizerService
{
    private HtmlSanitizer $beritaSanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)
            ->defaultAction(HtmlSanitizerAction::Drop)
            ->withMaxInputLength(-1)
            // Explicitly drop dangerous elements along with all their children
            ->dropElement('script')
            ->dropElement('style')
            ->dropElement('iframe')
            ->dropElement('object')
            ->dropElement('embed')
            ->dropElement('svg')
            ->dropElement('form')
            ->dropElement('math')
            ->dropElement('noscript')
            ->dropElement('template')
            ->dropElement('textarea')
            ->dropElement('title')
            // Strict allowlist of safe formatting & content elements
            ->allowElement('p')
            ->allowElement('br')
            ->allowElement('strong')
            ->allowElement('em')
            ->allowElement('u')
            ->allowElement('s')
            ->allowElement('h2')
            ->allowElement('h3')
            ->allowElement('h4')
            ->allowElement('ul')
            ->allowElement('ol')
            ->allowElement('li')
            ->allowElement('blockquote')
            ->allowElement('figure')
            ->allowElement('figcaption')
            ->allowElement('a', ['href', 'rel'])
            ->allowElement('img', ['src', 'alt'])
            // Strict URL rules
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks(false)
            ->allowMediaSchemes(['https'])
            ->allowRelativeMedias(true)
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withAttributeSanitizer($this->createImgSrcSanitizer());

        $this->beritaSanitizer = new HtmlSanitizer($config);
    }

    /**
     * Sanitize rich HTML berita content against the strict allowlist.
     */
    public function sanitizeBeritaHtml(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        return $this->beritaSanitizer->sanitize($html);
    }

    /**
     * Sanitize excerpt to plain text without any HTML tags or script payloads.
     */
    public function sanitizePlainText(?string $text): string
    {
        if ($text === null || trim($text) === '') {
            return '';
        }

        // First run strict sanitizer to drop <script>/<style>/<svg> contents cleanly, then strip tags
        $cleanHtml = $this->beritaSanitizer->sanitize($text);

        return trim(html_entity_decode(strip_tags($cleanHtml), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Enforce that <img src="..."> uses ONLY https:// or own storage paths (/storage/... or /api/storage/...),
     * rejecting http://, data:, javascript:, protocol-relative //, and traversal segments.
     */
    private function createImgSrcSanitizer(): AttributeSanitizerInterface
    {
        return new class implements AttributeSanitizerInterface
        {
            public function getSupportedElements(): ?array
            {
                return ['img'];
            }

            public function getSupportedAttributes(): ?array
            {
                return ['src'];
            }

            public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
            {
                $trimmed = trim($value);
                if ($trimmed === '' || str_contains($trimmed, "\0")) {
                    return null;
                }

                // Reject protocol-relative URLs (//evil.com) or control characters
                if (str_starts_with($trimmed, '//') || preg_match('/[\x00-\x1F\x7F]/', $trimmed)) {
                    return null;
                }

                // Reject traversal sequences
                if (str_contains($trimmed, '..')) {
                    return null;
                }

                // Allow HTTPS URLs
                if (preg_match('#^https://[a-zA-Z0-9.-]+(?::\d+)?(?:/[^\s]*)?$#i', $trimmed)) {
                    return $trimmed;
                }

                // Allow own storage relative paths only (/storage/... or storage/... or /api/storage/...)
                if (preg_match('#^(?:/api/storage/|/storage/|storage/)[a-zA-Z0-9._/\-]+$#', $trimmed)) {
                    return str_starts_with($trimmed, '/') ? $trimmed : '/'.$trimmed;
                }

                // Allow local SeaweedFS dev asset URLs ONLY in local/testing
                if (
                    app()->environment(['local', 'testing'])
                    && preg_match('#^http://(?:127\.0\.0\.1|localhost):8333/[a-zA-Z0-9._/\-]+$#i', $trimmed)
                ) {
                    return $trimmed;
                }

                return null;
            }
        };
    }
}
