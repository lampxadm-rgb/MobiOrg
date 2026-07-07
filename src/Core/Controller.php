<?php

namespace App\Core;

abstract class Controller
{
    /**
     * Renderizza una vista all'interno del layout principale
     */
    protected function render(string $viewPath, array $data = [], string $layout = 'layout')
    {
        // Estrai i dati per renderli disponibili come variabili nella vista
        extract($data);

        // Gestione Flash Messages (leggo e pulisco dalla sessione)
        $flash = $_SESSION['flash'] ?? null;
        if ($flash) {
            unset($_SESSION['flash']);
        }

        // Bufferizzazione del contenuto della vista specifica
        ob_start();
        $viewFile = __DIR__ . '/../../templates/' . $viewPath . '.php';
        
        if (file_exists($viewFile)) {
            require $viewFile;
        } else {
            echo "Viiew file not found: $viewPath";
        }
        
        $content = ob_get_clean();

        // Includi il layout principale che avvolgerà il contenuto
        require_once __DIR__ . '/../../templates/' . $layout . '.php';
    }

    /**
     * Renderizza una vista parziale (senza layout).
     * Utile per HTMX o inclusioni parziali.
     */
    protected function renderPartial(string $viewPath, array $data = [])
    {
        extract($data);
        $viewFile = __DIR__ . '/../../templates/' . $viewPath . '.php';
        
        if (file_exists($viewFile)) {
            require $viewFile;
        } else {
            echo "Partial view not found: $viewPath";
        }
    }

    /**
     * Ritorna una risposta JSON (utile per AJAX) ed esce
     */
    protected function jsonResponse(array $data, int $statusCode = 200)
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }

    /**
     * Esegue un redirect (Pattern PRG)
     */
    protected function redirect(string $url)
    {
        if ($this->isHtmx()) {
            // For HTMX, doing a 302 would cause the XHR to transparently follow it.
            // We want HTMX to perform a top-level redirect instead, so we return a 200 
            // with the HX-Redirect header.
            http_response_code(200);
            header("HX-Redirect: " . $url);
        } else {
            header("Location: " . $url);
        }
        exit;
    }

    /**
     * Set a flash message.
     * With HTMX support:
     * - If standard request -> Session Flash (Redirect/Next Request)
     * - If HTMX request -> Trigger event immediately via Header
     *   (Frontend JS must listen for 'showMessage' event)
     */
    protected function addFlash(string $type, string $message)
    {
        // 1. Always set session as fallback (e.g. for redirects)
        $_SESSION['flash'] = [
            'type' => $type,
            'message' => $message
        ];

        // 2. If it is an HTMX request, we try to trigger it immediately.
        // NOTE: If we redirect after this, the session flash will be shown on next page load.
        // If we don't redirect (e.g. partially update), the JS event will show it.
        // To avoid duplication on next reload if we didn't redirect, we could clear session...
        // but since we don't know if we redirect yet, we leave it.
        // The duplicate is acceptable (better safe than sorry) or we clear it in a middleware.
        // For MVP, letting it be potential duplicate on F5 is fine, it ensures message is seen.
        
        if ($this->isHtmx()) {
            $existingHeader = $this->getHeader('HX-Trigger');
            $triggers = $existingHeader ? json_decode($existingHeader, true) : [];
            
            $triggers['showMessage'] = ['type' => $type, 'message' => $message];
            
            // Remove old header if exists to avoid duplication/conflict
            header_remove('HX-Trigger');
            header('HX-Trigger: ' . json_encode($triggers));
        }
    }

    private function getHeader(string $name): ?string
    {
        foreach (headers_list() as $header) {
            // Case-insensitive check
            if (stripos($header, $name . ':') === 0) {
                return trim(substr($header, strlen($name) + 1));
            }
        }
        return null;
    }
    
    /**
     * Verifica se la richiesta è POST
     */
    protected function isPost(): bool
    {
        return $_SERVER['REQUEST_METHOD'] === 'POST';
    }

    /**
     * Verifica se la richiesta è posta da HTMX
     */
    protected function isHtmx(): bool
    {
        return isset($_SERVER['HTTP_HX_REQUEST']);
    }

    // --- Request Input Helpers (Phase 3) ---

    /**
     * Get a POST field value with a default.
     */
    protected function getPost(string $key, mixed $default = ''): mixed
    {
        return $_POST[$key] ?? $default;
    }

    /**
     * Get a POST field as int with a default.
     */
    protected function getInt(string $key, int $default = 0): int
    {
        return isset($_POST[$key]) ? (int)$_POST[$key] : $default;
    }

    /**
     * Get a GET field value with a default.
     */
    protected function getQuery(string $key, mixed $default = ''): mixed
    {
        return $_GET[$key] ?? $default;
    }

    /**
     * Get a GET field as int with a default.
     */
    protected function getQueryInt(string $key, int $default = 0): int
    {
        return isset($_GET[$key]) ? (int)$_GET[$key] : $default;
    }

    /**
     * Get the path component of the HTTP referer (without query string).
     * Returns '' if no referer is available.
     */
    protected function getRefererPath(): string
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        if ($referer === '') {
            return '';
        }
        return (string)parse_url($referer, PHP_URL_PATH);
    }

    /**
     * Get a trimmed string from POST (convenience for form fields).
     */
    protected function getPostString(string $key, string $default = ''): string
    {
        return trim((string)($_POST[$key] ?? $default));
    }


    /**
     * Helper per controllare il ruolo dell'utente corrente.
     * Se l'utente non ha il ruolo richiesto, reindirizza alla home o lancia eccezione.
     */
    protected function requireRole(\App\Enum\SystemRole $role)
    {
        if (!function_exists('user_can') || !user_can($role)) {
            $this->redirect('/');
        }
    }

    /**
     * Require a role or redirect with a flash error message.
     * Unlike requireRole() (which silently redirects to /), this shows a flash
     * and redirects to $fallback (defaults to /).
     *
     * @param \App\Enum\SystemRole $role     The required role
     * @param string $fallback               Redirect URL on failure
     * @param string|null $flashMessage      Custom flash message (defaults to i18n 'messages.unauthorized')
     */
    protected function requireRoleOrFlash(\App\Enum\SystemRole $role, string $fallback = '/', ?string $flashMessage = null): void
    {
        if (!user_can($role)) {
            $this->addFlash('error', $flashMessage ?? trans('messages.unauthorized'));
            $this->redirect($fallback);
        }
    }

    /**
     * Require at least one of the given roles, or redirect with flash.
     *
     * @param \App\Enum\SystemRole[] $roles   Any of these roles grants access
     * @param string $fallback                Redirect URL on failure
     * @param string|null $flashMessage       Custom flash message
     */
    protected function requireAnyRole(array $roles, string $fallback = '/', ?string $flashMessage = null): void
    {
        $hasAny = false;
        foreach ($roles as $role) {
            if ($role instanceof \App\Enum\SystemRole && user_can($role)) {
                $hasAny = true;
                break;
            }
        }
        if (!$hasAny) {
            $this->addFlash('error', $flashMessage ?? trans('messages.unauthorized'));
            $this->redirect($fallback);
        }
    }

    /**
     * Check if the current user has any of the given roles (non-redirecting check).
     *
     * @param \App\Enum\SystemRole[] $roles
     */
    protected function hasAnyRole(array $roles): bool
    {
        foreach ($roles as $role) {
            if ($role instanceof \App\Enum\SystemRole && user_can($role)) {
                return true;
            }
        }
        return false;
    }
}
