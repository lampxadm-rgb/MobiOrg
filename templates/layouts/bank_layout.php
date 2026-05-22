<?php
// Store original content
$bankInnerContent = $content ?? '';

// Capture new content with banner
ob_start();

// Title / Back Button logic can be injected here or kept in views. 
// The user asked for "Il banner da riga 12 a riga 37 dovrebbe diventare sempre visibile in tutta la sezione bank/ e sottosezioni"
require __DIR__ . '/../bank/_funds_banner.php';
echo $bankInnerContent;

$content = ob_get_clean();

// Pass to main layout
require __DIR__ . '/../layout.php';
