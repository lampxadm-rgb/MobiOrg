<?php

namespace App\Controller;

use App\Core\Controller;
use App\Model\User;

class HomeController extends Controller
{
    /**
     * Public launch page for Star Comms desktop protocol.
     *
     * Discord embeds don't make non-HTTP protocols (starcomms://) clickable,
     * so we expose an HTTP endpoint that renders a minimal HTML page with
     * JavaScript that sets window.location.href to the starcomms:// URI.
     * A 302 redirect to a non-HTTP protocol leaves the browser tab stuck
     * in a loading state; the JS approach resolves immediately and the
     * page shows a fallback message if the protocol is not registered.
     *
     * Validates rigorously that the uri query param starts with "starcomms://"
     * to prevent open-redirect attacks. Returns 400 on invalid/missing input.
     * No auth, no CSRF (public GET route).
     */
    public function scLaunch(): void
    {
        $uri = $_GET['uri'] ?? '';

        if ($uri === '' || !str_starts_with($uri, 'starcomms://')) {
            http_response_code(400);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Invalid Star Comms launch URI.';
            return;
        }

        // Prevent header injection (no newlines in URI)
        if (preg_match('/[\r\n]/', $uri)) {
            http_response_code(400);
            return;
        }

        // Escape for safe embedding in HTML/JS
        $jsUri = json_encode($uri, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');
        // No-cache so the page always re-evaluates the protocol
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');

        echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Star Comms</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:system-ui,-apple-system,sans-serif;background:#1a1a2e;color:#e0e0e0;
  display:flex;align-items:center;justify-content:center;min-height:100vh;text-align:center}
.card{max-width:420px;padding:2rem}
.spinner-grow{width:2rem;height:2rem;background:#6c5ce7;border-radius:50%;
  display:inline-block;animation:sg 1s infinite;margin-bottom:1rem}
@keyframes sg{0%,100%{transform:scale(0)}50%{transform:scale(1)}}
h1{font-size:1.25rem;margin-bottom:.5rem}
p{color:#a0a0b0;font-size:.9rem;line-height:1.5}
.fallback{margin-top:1.5rem;padding:1rem;background:#2d2d44;border-radius:8px;display:none}
.fallback a{color:#6c5ce7;text-decoration:none}
.fallback a:hover{text-decoration:underline}
</style>
</head>
<body>
<div class="card">
<div class="spinner-grow"></div>
<h1>Avvio Star Comms&hellip;</h1>
<p>Apertura dell'applicazione desktop.</p>
<div class="fallback" id="fallback">
<p>Star Comms non si &egrave; aperto?</p>
<p style="margin-top:.5rem">Verifica che l'app sia installata e il protocollo <code>starcomms://</code> registrato.</p>
</div>
</div>
<script>
(function(){
  var uri = $jsUri;
  // Attempt to launch the starcomms:// protocol
  window.location.href = uri;
  // Show fallback after 3s if the page is still visible (protocol not registered)
  setTimeout(function(){
    var fb = document.getElementById('fallback');
    if (fb) fb.style.display = 'block';
  }, 3000);
})();
</script>
</body>
</html>
HTML;
    }

    public function index()
    {
        if (isset($_SESSION['user_id'])) {
            // Utente autenticato: Dashboard
            $userService = new \App\Service\UserService();
            $user = $userService->find((int)$_SESSION['user_id']);
            
            $data = [
                "pageTitle" => trans('dashboard.title'),
                "user" => $user
            ];
            
            $this->render('home/dashboard', $data);
        } else {
            // Utente non autenticato: Public Home
            $data = [
                "pageTitle" => trans('home_public.title')
            ];
            
            $this->render('home/public', $data);
        }
    }
}
