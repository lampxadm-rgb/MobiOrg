<?php

namespace App\Service\HomepageTemplate;

class PaperTemplate extends AbstractHomepageTemplate
{
    public function render(array $orgData): string
    {
        $logoSrc = $this->imgToBase64($orgData['logo'] ?? null);
        $bannerSrc = $this->imgToBase64($orgData['banner'] ?? null);
        $focusPrimarySrc = $this->imgToBase64($orgData['focus']['primary']['image'] ?? null);
        $focusSecondarySrc = $this->imgToBase64($orgData['focus']['secondary']['image'] ?? null);

        // Escape outputs
        $orgName = htmlspecialchars($orgData['name'] ?? '');
        $orgSid = htmlspecialchars($orgData['sid'] ?? '');
        $currentDate = date('F j, Y');
        
        // Articles HTML (Already HTML from API, but be careful. Legacy code uses it directly.)
        $headlineHtml = $orgData['headline']['html'] ?? '';
        $historyHtml = $orgData['history']['html'] ?? '';
        $manifestoHtml = $orgData['manifesto']['html'] ?? '';
        $charterHtml = $orgData['charter']['html'] ?? '';

        // Stats
        $members = $orgData['members'] ?? 0;
        $lang = htmlspecialchars($orgData['lang'] ?? '');
        $archetype = htmlspecialchars($orgData['archetype'] ?? '');
        $commitment = htmlspecialchars($orgData['commitment'] ?? '');
        $recruiting = ($orgData['recruiting'] ?? false) ? 'Aperto' : 'Chiuso';

        // Focus
        $focusPrimaryName = htmlspecialchars($orgData['focus']['primary']['name'] ?? '');
        $focusSecondaryName = htmlspecialchars($orgData['focus']['secondary']['name'] ?? '');

        // HTML Template
        return <<<HTML
<style>
    .newspaper-container {
        padding: 0;
        /*background-color: #1a1a1a; *//* Dark background for contrast */
        display: flex;
        justify-content: center;
    }

    .newspaper {
        font-family: 'Georgia', 'Times New Roman', Times, serif;
        background-color: #fdfbf7; /* Dirty white */
        /* Complex background for texture and creases */
        background-image: 
            /* Subtle grid */
            linear-gradient(90deg, rgba(0,0,0,0.05) 1px, transparent 1px),
            linear-gradient(rgba(0,0,0,0.05) 1px, transparent 1px),
            /* Stronger creases simulation */
            linear-gradient(175deg, transparent 90%, rgba(0,0,0,0.15) 90%, transparent 90.5%),
            linear-gradient(5deg, transparent 85%, rgba(0,0,0,0.12) 85%, transparent 85.5%),
            linear-gradient(85deg, transparent 30%, rgba(0,0,0,0.10) 30%, transparent 30.5%),
            /* General dirt/vignette - darker edges */
            radial-gradient(circle at 50% 50%, rgba(255,255,255,0.8) 40%, rgba(160, 150, 130, 0.2) 100%);
        background-size: 20px 20px, 20px 20px, 100% 100%, 100% 100%, 100% 100%, 100% 100%;
        color: #1a1a1a;
        padding: 10px;
        max-width: 1100px;
        width: 100%;
        margin: 0 auto;
        position: relative;
        /* Deep inset shadow for worn edges */
        box-shadow: 
            0 1px 4px rgba(0,0,0,0.3),
            inset 0 0 100px rgba(139, 69, 19, 0.2);
        border: 1px solid #dcdcdc;
    }
    
    /* Fold effect */
    .newspaper::before {
        content: "";
        position: absolute;
        top: 0;
        bottom: 0;
        left: 50%;
        width: 1px;
        background: rgba(0,0,0,0.15);
        box-shadow: 0 0 6px rgba(0,0,0,0.1);
        pointer-events: none;
        z-index: 2;
    }

    /* Wear and tear corners and stains */
    .newspaper::after {
        content: "";
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        /* Stains - more visible */
        background-image: 
            radial-gradient(circle at 20% 20%, rgba(139, 69, 19, 0.15) 0%, transparent 20%),
            radial-gradient(circle at 80% 80%, rgba(139, 69, 19, 0.15) 0%, transparent 25%),
            radial-gradient(circle at 40% 60%, rgba(0, 0, 0, 0.08) 0%, transparent 10%);
        box-shadow: inset 0 0 60px rgba(0,0,0,0.1);
        pointer-events: none;
        z-index: 1;
    }
    
    .newspaper a {
        color: #1a1a1a;
        text-decoration: underline;
    }

    /* Header */
    .news-header {
        text-align: center;
        margin-bottom: 30px;
        position: relative;
        border-bottom: 3px double #1a1a1a;
        padding-bottom: 20px;
    }
    
    .news-logo {
        max-width: 120px;
        margin-bottom: 15px;
        /* Grayscale and high contrast for bad print look */
        filter: grayscale(1) contrast(1.5) brightness(0.9);
        opacity: 0.9;
    }
    
    .news-title {
        font-family: 'Playfair Display', 'Times New Roman', serif;
        font-size: 4.5em;
        font-weight: 900;
        text-transform: uppercase;
        margin: 0;
        line-height: 0.9;
        letter-spacing: -2px;
        text-shadow: 1px 1px 0px rgba(0,0,0,0.1);
        color: #000;
        white-space: nowrap;
    }
    
    .news-meta {
        border-top: 1px solid #1a1a1a;
        border-bottom: 1px solid #1a1a1a;
        padding: 5px 0;
        margin-top: 15px;
        display: flex;
        justify-content: space-between;
        text-transform: uppercase;
        font-size: 0.8em;
        font-weight: bold;
        letter-spacing: 1px;
    }

    /* Banner */
    .news-banner {
        width: 100%;
        margin-bottom: 30px;
        border: 1px solid #888;
        padding: 3px;
        background: #fff;
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    }
    .news-banner img {
        width: 100%;
        height: auto;
        display: block;
        /* Grayscale print look */
        filter: grayscale(1) contrast(1.2) brightness(0.95);
    }

    /* Layout */
    .news-grid {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 40px;
    }

    @media (max-width: 768px) {
        .news-grid {
            grid-template-columns: 1fr;
        }
        .newspaper::before { display: none; } /* Hide fold on mobile */
    }

    @media (max-width: 576px) {
        .news-title { font-size: 2.5em; }
    }
    /* Articles */
    .article {
        margin-bottom: 30px;
        position: relative;
    }
    
    .article-title {
        font-family: 'Playfair Display', serif;
        font-size: 2em;
        font-weight: bold;
        margin-bottom: 10px;
        line-height: 1.1;
    }
    
    .article-content {
        text-align: justify;
        line-height: 1.5;
        font-size: 1.05em;
    }
    
    .article-content p {
        margin-bottom: 15px;
    }

    /* Drop Cap */
    .drop-cap::first-letter {
        float: left;
        font-size: 3.8em;
        line-height: 0.8;
        padding-right: 8px;
        padding-top: 4px;
        font-family: 'Playfair Display', serif;
        font-weight: bold;
        color: #2c2c2c;
    }

    /* Sidebar / Stats */
    .stat-box {
        background: rgba(0,0,0,0.03);
        padding: 15px;
        border: 1px solid #c0b090;
        margin-bottom: 30px;
    }
    
    .stat-title {
        text-transform: uppercase;
        font-weight: bold;
        border-bottom: 2px solid #2c2c2c;
        margin-bottom: 10px;
        padding-bottom: 2px;
        text-align: center;
        font-size: 0.9em;
        letter-spacing: 1px;
    }

    .focus-item {
        display: flex;
        align-items: center;
        margin-bottom: 15px;
        border-bottom: 1px dashed #ccc;
        padding-bottom: 10px;
    }
    
    .focus-item:last-child {
        border-bottom: none;
    }
    
    .focus-item img {
        width: 50px;
        height: 50px;
        margin-right: 15px;
        border-radius: 50%;
        border: 2px solid #2c2c2c;
        filter: sepia(0.5);
    }

    .markitup-text p {
        margin-bottom: 10px;
    }
    
    .caps {
        font-variant: small-caps;
    }
</style>

<div class="newspaper-container">
<div class="newspaper">
    <div class="news-header">
        <img src="{$logoSrc}" alt="Logo" class="news-logo">
        <h1 class="news-title">{$orgName}</h1>
        <div class="news-meta">
            <span>Vol. 1, No. 1</span>
            <span>{$currentDate}</span>
            <span>{$orgSid} Edition</span>
        </div>
    </div>

    <div class="news-banner"><img src="{$bannerSrc}" alt="Banner"></div>

    <div class="news-grid">
        
        <!-- Main Column -->
        <div class="main-column">
            
            <div class="article">
                <div class="article-title">Editoriale</div>
                <div class="article-content drop-cap">{$headlineHtml}</div>
            </div>

            <div class="article">
                <div class="article-title">La Nostra Storia</div>
                <div class="article-content">{$historyHtml}</div>
            </div>
            
        </div>

        <!-- Side Column -->
        <div class="side-column">
            
            <div class="stat-box">
                <div class="stat-title">Dati Organizzazione</div>
                <p><strong>Membri:</strong> {$members}</p>
                <p><strong>Lingua:</strong> {$lang}</p>
                <p><strong>Archetipo:</strong> {$archetype}</p>
                <p><strong>Impegno:</strong> {$commitment}</p>
                <p><strong>Reclutamento:</strong> {$recruiting}</p>
            </div>

            <div class="stat-box">
                <div class="stat-title">Focus Operativo</div>
                <div class="focus-item">
                    <img src="{$focusPrimarySrc}" alt="Primary Focus">
                    <div><strong>Primario:</strong><br>{$focusPrimaryName}</div>
                </div>
                <div class="focus-item">
                    <img src="{$focusSecondarySrc}" alt="Secondary Focus">
                    <div><strong>Secondario:</strong><br>{$focusSecondaryName}</div>
                </div>
            </div>

            <div class="article">
                <div class="article-title">Manifesto</div>
                <div class="article-content" style="font-size: 0.9em; font-style: italic;">{$manifestoHtml}</div>
            </div>
            
            <div class="article">
                <div class="article-title">Regolamento</div>
                <div class="article-content" style="font-size: 0.9em;">{$charterHtml}</div>
            </div>

        </div>
    </div>
</div>
</div>
HTML;
    }
}
