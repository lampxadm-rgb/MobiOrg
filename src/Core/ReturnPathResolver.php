<?php

declare(strict_types=1);

namespace App\Core;

/**
 * ReturnPathResolver
 *
 * Reusable trait for the "return path" pattern used across domains
 * (Assets, Bank, Operations) to preserve the user's navigation context
 * (role-specific page, filtered list, detail view) across modal/form
 * interactions.
 *
 * Usage in a controller:
 *   use ReturnPathResolver;
 *   // then call:
 *   $path = $this->deriveReturnPath('/assets');           // for GET (modal open)
 *   $path = $this->resolveReturnPath('/assets');          // for POST (form submit)
 *   $path = $this->extractDomainPath('/bank', $url);      // low-level helper
 *
 * The prefix (e.g. '/assets', '/bank', '/operation') is validated to
 * prevent open-redirect attacks.
 */
trait ReturnPathResolver
{
    /**
     * Derive the return path for modals/actions from the current request.
     *
     * Priority:
     *  1. Explicit `$_GET['from']` (passed by modal-opening buttons)
     *  2. `$_POST['return_path']` (from a submitted form)
     *  3. Parse the HTTP referer for a known {prefix} path
     *  4. Parse the current REQUEST_URI for a known {prefix} path
     *  5. Default to $default
     *
     * @param string $default  Fallback path (e.g. '/assets', '/bank')
     * @param string $prefix   Domain prefix to validate (defaults to $default)
     */
    protected function deriveReturnPath(string $default = '/assets', string $prefix = ''): string
    {
        $prefix = $prefix !== '' ? $prefix : $default;

        // 1. Explicit `from` query param (set by modal-opening buttons)
        $candidate = trim((string)($_GET['from'] ?? ''));

        // 2. POST return_path
        if ($candidate === '') {
            $candidate = trim((string)($_POST['return_path'] ?? ''));
        }

        // 3. Parse referer
        if ($candidate === '') {
            $candidate = $this->extractDomainPath($prefix, (string)($_SERVER['HTTP_REFERER'] ?? ''));
        }

        // 4. Parse current REQUEST_URI
        if ($candidate === '') {
            $candidate = $this->extractDomainPath($prefix, (string)($_SERVER['REQUEST_URI'] ?? ''));
        }

        // 5. Default
        if ($candidate === '') {
            $candidate = $default;
        }

        return $candidate;
    }

    /**
     * Validate and sanitize a return path submitted via POST.
     * Falls back to $default if invalid/missing.
     *
     * @param string $default     Fallback path (e.g. '/assets', '/bank')
     * @param string $fieldName   POST field name carrying the return path
     * @param string $prefix      Domain prefix to validate (defaults to $default)
     */
    protected function resolveReturnPath(string $default = '/assets', string $fieldName = 'return_path', string $prefix = ''): string
    {
        $prefix = $prefix !== '' ? $prefix : $default;
        $returnPath = trim((string)($_POST[$fieldName] ?? ''));
        if ($returnPath === '' || !str_starts_with($returnPath, $prefix)) {
            return $default;
        }
        return $returnPath;
    }

    /**
     * Extract a valid {prefix} or {prefix}/{sub} path from a URL.
     * Returns '' if no valid domain path is found.
     *
     * @param string $prefix  Domain prefix (e.g. '/assets', '/bank')
     * @param string $url     Full URL or path to extract from
     */
    protected function extractDomainPath(string $prefix, string $url): string
    {
        if ($url === '' || $prefix === '') {
            return '';
        }
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        if ($path === '') {
            return '';
        }
        // Escape prefix for use in regex (handles slashes)
        $escapedPrefix = preg_quote($prefix, '#');
        // Match the prefix optionally followed by a known sub-path segment
        if (preg_match('#^(' . $escapedPrefix . '(?:/[a-z0-9_-]+)?)($|/)#', $path, $m)) {
            return $m[1];
        }
        return '';
    }
}