<?php

namespace App\Service\HomepageTemplate;

class NewUnitedTemplate extends AbstractHomepageTemplate
{
    public function render(array $orgData): string
    {
        $logoSrc = $this->imgToBase64($orgData['logo'] ?? null);
        $bannerSrc = $this->imgToBase64($orgData['banner'] ?? null);
        $focusPrimarySrc = $this->imgToBase64($orgData['focus']['primary']['image'] ?? null);
        $focusSecondarySrc = $this->imgToBase64($orgData['focus']['secondary']['image'] ?? null);

        $orgName = htmlspecialchars($orgData['name'] ?? '');
        $orgSid = htmlspecialchars($orgData['sid'] ?? '');
        
        $headlineHtml = $orgData['headline']['html'] ?? '';
        $historyHtml = $orgData['history']['html'] ?? '';
        $manifestoHtml = $orgData['manifesto']['html'] ?? '';
        $charterHtml = $orgData['charter']['html'] ?? '';

        $members = $orgData['members'] ?? 0;
        $lang = htmlspecialchars($orgData['lang'] ?? '');
        $archetype = htmlspecialchars($orgData['archetype'] ?? '');
        $commitment = htmlspecialchars($orgData['commitment'] ?? '');
        
        $recruiting = ($orgData['recruiting'] ?? false) ? 'Aperto' : 'Chiuso';

        $focusPrimaryName = htmlspecialchars($orgData['focus']['primary']['name'] ?? '');
        $focusSecondaryName = htmlspecialchars($orgData['focus']['secondary']['name'] ?? '');


        return <<<HTML
<link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@400;600&display=swap" rel="stylesheet">
<style>
  body { font-family: 'Rajdhani', sans-serif; }
</style>
<style>
:root {
  --sc-cyan: #00d1ff;
  --sc-bg: rgba(5, 25, 35, 0.85);
  --sc-glow: 0 0 10px rgba(0, 209, 255, 0.3);
}

body {
  background-color: #050a0f; /* Sfondo scuro per simulare lo spazio */
  color: #e0faff;
  font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
  margin: 0;
  padding: 0;
}

.monitor-frame {
    padding: 0;
    /*background-color: #1a1a1a; *//* Dark background for contrast */
    display: flex;
    justify-content: center;
}
/* Contenitore Effetto Vetro */
.screen-content {
  background: var(--sc-bg); /* Sfondo solido */
  position: relative;
  overflow: hidden;
  animation: flicker 0.15s infinite;
  border: 1px solid rgba(0, 209, 255, 0.2);
  border-radius: 40px; /* Bordi molto arrotondati come da immagine */
  padding: 30px;
  box-shadow: inset 0 0 50px rgba(0, 209, 255, 0.1), var(--sc-glow);
  max-width: 1200px;
  margin: auto;
  min-height: 80vh;
}
.screen-content::after {
  content: "";
  position: absolute;
  top: 0; left: 0; width: 200%; height: 200%;
  /* Un raggio di luce bianca molto soffusa a 45 gradi */
  background: linear-gradient(30deg, 
    rgba(255,255,255,0) 45%, 
    rgba(255,255,255,0.08) 50%, 
    rgba(255,255,255,0) 55%);
  pointer-events: none;
  z-index: 20; /* Sopra le scanlines */
  transform: translate(-50%, -50%);
}
/* --- HEADER LAYOUT --- */
.main-header {
  display: flex;
  align-items: center; /* Allineamento verticale perfetto */
  justify-content: space-between;
  width: 100%;
  margin-bottom: 40px;
  height: 60px;
  position: relative;
}

/* --- LE LINEE (SFUMATE) --- */
.tech-line {
  flex-grow: 1;
  height: 1px;
  opacity: 0.7;
}

/* Linea Sinistra: solida a sinistra, sfuma a destra */
.line-left {
  background: linear-gradient(90deg, 
    var(--sc-cyan) 0%, 
    rgba(0, 209, 255, 0.4) 80%, 
    transparent 100%);
  box-shadow: -2px 0 5px var(--sc-cyan);
}

/* Linea Destra: sfuma a sinistra, solida a destra */
.line-right {
  background: linear-gradient(90deg, 
    transparent 0%, 
    rgba(0, 209, 255, 0.4) 20%, 
    var(--sc-cyan) 100%);
  box-shadow: 2px 0 5px var(--sc-cyan);
}
/* --- RIQUADRI LATERALI (PILLOLE) --- */
.side-box {
  display: flex;
  align-items: center; /* Centra verticalmente testo e linea */
  gap: 12px;           /* Spazio tra testo e linea */
  height: auto;        /* Permette al box di espandersi per le 2 righe */
  padding: 5px 15px;   /* Padding bilanciato */
  min-height: 34px;

  border: 1px solid var(--sc-cyan);
  
  align-items: center;
  background: rgba(5, 25, 35, 0.6);
  border-radius: 20px; /* Forma a pillola come ScreenShot-2026-02-12_20-06-03-0D8.jpg */
  color: var(--sc-cyan);
}
.box-segment {
  font-size: 0.65rem;  /* Testo piccolo e tecnico */
  line-height: 1.2;    /* Interlinea compatta */
  text-align: left;
  color: var(--sc-cyan);
  white-space: nowrap;
}
.v-divider {
  width: 1px;
  height: 22px;        /* Altezza della linea (non tocca i bordi del box) */
  background: var(--sc-cyan);
  opacity: 0.5;
  box-shadow: 0 0 5px var(--sc-cyan); /* Leggero glow come nell'immagine */
}
/* --- CONTENITORE CENTRALE --- */
.header-center {
  display: flex;
  flex-direction: row; /* Forza la disposizione orizzontale */
  align-items: center; /* Allinea barre e titolo sulla linea */
  gap: 15px;
  padding: 0 25px;
  background: transparent;
  white-space: nowrap; /* Impedisce al testo di andare a capo */
  flex-shrink: 0;
  
}

.header-center h1 {
  margin: 0;
  padding: 0 0;
  font-size: 2.2rem;

  letter-spacing: 6px;
  color: #fff;
  text-shadow: 0 0 15px rgba(0, 209, 255, 0.6);
  white-space: nowrap;
  position: relative;
  /* top: 50%;
  transform: translateY(-50%); */
}
/* Regola comune per entrambe le linee */
.header-center h1::before,
.header-center h1::after {
  content: "";
  position: absolute;
  left: -150px;
  right: -150px;
  height: 1px;
  /* Gradiente: solido al centro, trasparente ai lati */
  background: radial-gradient(circle, 
    var(--sc-cyan) 0%, 
    rgba(0, 209, 255, 0.4) 60%, 
    transparent 100%);
  box-shadow: 0 0 8px var(--sc-cyan);
  opacity: 0.6;
}

/* Linea sopra */
.header-center h1::before {
  top: 10px;
}

/* Linea sotto */
.header-center h1::after {
  bottom: 10px;
}
/* --- BARRE LOGO --- */
.logo-bars {
  display: flex;
  align-items: flex-end; /* Le barre poggiano sulla base */
  height: 25px; /* Altezza massima del blocco barre */
  gap: 3px;
  flex-shrink: 0;
}

.bar {
  background-color: var(--sc-cyan);
  box-shadow: 0 0 8px var(--sc-cyan);
  height: 100%;
}

/* Larghezza progressiva delle barre */
.b1 { width: 1px; opacity: 0.4; }
.b2 { width: 2px; opacity: 0.6; }
.b3 { width: 4px; opacity: 0.8; }
.b4 { width: 6px; opacity: 0.9; }
.b5 { width: 8px; opacity: 1; }

h1, h2, h3 {
  font-family: 'Rajdhani', sans-serif;
  text-shadow: 0 0 10px rgba(0, 209, 255, 0.5);
  letter-spacing: 2px;
}

/* Effetto Scanlines (Linee orizzontali) */
.screen-content::before {
  content: " ";
  display: block;
  position: absolute;
  top: 0; left: 0; bottom: 0; right: 0;
  background: linear-gradient(rgba(18, 16, 16, 0) 50%, rgba(0, 0, 0, 0.1) 50%), 
              linear-gradient(90deg, rgba(255, 0, 0, 0.02), rgba(0, 255, 0, 0.01), rgba(0, 0, 255, 0.02));
  z-index: 10;
  background-size: 100% 4px, 3px 100%;
  pointer-events: none;
  border-radius: 40px;
}

.screen-content {
  animation: flicker 0.15s infinite;
  position: relative;
  overflow: hidden; /* Importante per le scanlines */
}

/* Animazione Sfarfallio */
@keyframes flicker {
  0% { opacity: 0.97; }
  5% { opacity: 0.92; }
  10% { opacity: 0.98; }
  15% { opacity: 0.94; }
  20% { opacity: 0.99; }
  100% { opacity: 1; }
}

.main-container {
  display: flex;
  flex-direction: column;
  gap: 30px;
  position: relative;
  z-index: 5;
}

/* --- RIGA SUPERIORE (Immagine, Logo, Focus) --- */

.top-row {
  display: grid;
  grid-template-columns: 0.8fr 2.5fr 1fr;
  gap: 20px;
  align-items: stretch;
}

.image-box {
  border: 1px solid rgba(0, 209, 255, 0.3);
  background: rgba(0, 209, 255, 0.05);
  padding: 10px;
  position: relative;
  border-radius: 15px;
}

.main-img {
  order: 2; /* Immagine al centro */
}

.main-img img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  filter: cyan; /* Opzionale: leggero filtro */
}

.logo-box {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  padding: 15px;
  border-radius: 15px;
}
.logo-placeholder {
  display: flex;
  justify-content: center;
  margin-bottom: 15px;
}

.logo-placeholder img {
  width: 100%; /* Si adatta alla larghezza stretta del box */
  max-width: 110px;
  height: auto;
}

.logo-text {
  font-size: 0.75rem; /* Testo più piccolo per stare nel box stretto */
  line-height: 1.3;
  margin-top: 10px;
  text-align: justify;
  border-radius: 15px;
}
.focus-box {
  order: 3; /* Focus a destra */
  border: 1px solid var(--sc-cyan);
  background: rgba(0, 209, 255, 0.1);
  padding: 15px;
  text-transform: uppercase;
  border-radius: 15px;
}

/*.focus-box h3 {
  font-size: 1rem;
  margin-top: 0;
  border-bottom: 1px solid var(--sc-cyan);
  padding-bottom: 5px;
}

.focus-text {
  font-size: 0.8rem;
  line-height: 1.8;
  color: var(--sc-cyan);
}*/

.focus-title {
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
    }

/* --- SEZIONE ARTICOLO --- */
.article {
  border-top: 2px solid rgba(0, 209, 255, 0.2);
  padding-top: 20px;
}

.article-body h1 {
  font-size: 1.8rem;
  color: var(--sc-cyan);
  margin-bottom: 15px;
}

.article-body p {
  column-count: 2; /* Divide il testo in due colonne come un giornale */
  column-gap: 40px;
  text-align: justify;
  font-size: 0.95rem;
  line-height: 1.6;
}

/* --- NEWS IN BASSO (Manifesto e Regolamento) --- */
.bottom-news {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 30px;
  margin-top: 20px;
}

.news-item {
  border-left: 3px solid var(--sc-cyan);
  padding-left: 20px;
  background: rgba(0, 209, 255, 0.03);
  padding: 15px;
  border-radius: 15px;
}

.news-item h4 {
  margin-top: 0;
  color: var(--sc-cyan);
  text-transform: uppercase;
}

@media (max-width: 992px) {
  .screen-content {
    padding:10px;
  }

  .main-header {
    flex-wrap: wrap;
    height: auto; /* L'altezza non deve essere più fissa */
    justify-content: center;
    gap: 0;
  }
  .header-center {
    flex: 0 0 100%;       /* Forza il blocco a occupare tutta la prima riga */
    order: -1;
    justify-content: center;
    padding: 0;
    margin-bottom: 10px;
  }
  .header-center h1 {
    font-size: 2.2rem;
    letter-spacing: 6px;
  }
  .logo-bars {
    align-items: flex-end; /* Le barre poggiano sulla base */
    height: 18px; /* Altezza massima del blocco barre */
  }
  /* Regola comune per entrambe le linee */
  .header-center h1::before,
  .header-center h1::after {
    left: -50px;
    right: -50px;
  }
  /* Linea sopra */
  .header-center h1::before {
    top: 6px;
  }

  /* Linea sotto */
  .header-center h1::after {
    bottom: 8px;
  }
}
/* Large screens: prevent wrapping so logo, main-img and focus stay on one row */

@media (max-width: 768px) {
  .screen-content {
    padding:10px;
  }
  .main-container { flex-direction: column; gap: 12px; }
  /* On small screens stack news items vertically */
  .bottom-news { flex-direction: column; }
  /* 1. Permettiamo all'header di andare a capo */
  .main-header {
    flex-wrap: wrap;
    height: auto; /* L'altezza non deve essere più fissa */
    justify-content: center;
    gap: 0;
  }

  /* 2. Portiamo il titolo in prima riga e lo centriamo */
  .header-center {
    flex: 0 0 100%;       /* Forza il blocco a occupare tutta la prima riga */
    order: -1;
    justify-content: center;
    padding: 0;
    margin-bottom: 10px;
  }

  /* Riduciamo leggermente il font su mobile per non farlo rompere */
  .header-center h1 {
    font-size: 1.6rem; 
    letter-spacing: 4px;
  }
  .line-left, .line-right, .tech-line {
    display: none !important;
  }

  .side-box {
    height: 40px;
    background: rgba(5, 25, 35, 0.8);
    border: 1px solid var(--sc-cyan);
    display: flex;
    align-items: center;
    padding: 0 ;
    margin:0;
    gap: 0;
  }

  /* Box di Sinistra: rimuoviamo il bordo destro e arrotondiamo solo a sinistra */
  .side-box:first-of-type {
    border-right: none;
    padding-left: 5px;
    border-radius: 20px 0 0 20px;
    margin-right: 0; /* Spazio per non farli toccare */
  }

  /* Box di Destra: rimuoviamo il bordo sinistro e arrotondiamo solo a destra */
  .side-box:last-of-type {
    border-left: none;
    padding-right: 5px;
    border-radius: 0 20px 20px 0;
    margin-left: 0; /* Spazio per non farli toccare */
  }

  /* La linea verticale in mezzo ai due box */
  .v-divider-mobile {
    width: 1px;
    height: 25px;
    background: var(--sc-cyan);
    box-shadow: 0 0 8px var(--sc-cyan);
    opacity: 0.8;
    margin:0;
    padding:0;
    gap:0;
  }

  .box-segment {
    font-size: 0.55rem;
    padding:5px;
    margin:0;
  }

  .logo-bars {
    align-items: flex-end; /* Le barre poggiano sulla base */
    height: 18px; /* Altezza massima del blocco barre */
  }
  
  .top-row {
    /* Due colonne per i box sopra, l'immagine andrà sotto */
    grid-template-columns: 1fr 1fr; 
    gap: 10px;
  }

  .logo-box {
    order: 1;
    grid-column: 1; /* Colonna sinistra */
  }

  .focus-box {
    order: 2;
    grid-column: 2; /* Colonna destra */
  }

  .article-body p {
    column-count: 1; /* Torna a colonna singola */
  }
  
  .bottom-news {
    grid-template-columns: 1fr;
  }

  .main-img {
    order: 3;
    grid-column: span 2; /* L'immagine occupa tutta la larghezza sotto i box */
    height: 200px;
  }
  
  .logo-placeholder img {
    max-width: 220px; /* Logo più piccolo su mobile */
  }
}
</style>
<div class="monitor-frame">
  <div class="screen-content">

    <header class="main-header">
      <div class="side-box">
        <div class="box-segment">Membri:<br>{$members}</div>
        <div class="v-divider"></div>
        <div class="box-segment">Lingua:<br>{$lang}</div>
        <div class="v-divider"></div>
        <div class="box-segment">Reclutamento:<br>{$recruiting}</div>
      </div>

      <div class="tech-line line-left"></div>

      <div class="header-center">
        <div class="logo-bars">
          <span class="bar b1"></span>
          <span class="bar b2"></span>
          <span class="bar b3"></span>
          <span class="bar b4"></span>
          <span class="bar b5"></span>
        </div>
        <h1>{$orgName}</h1>
      </div>

      <div class="tech-line line-right"></div>
      <div class="v-divider-mobile"></div>
      <div class="side-box">
          <div class="box-segment">Archetipo:<br>{$archetype}</div>
          <div class="v-divider"></div>
          <div class="box-segment">Impegno:<br>{$commitment}</div>
      </div>
    </header>

    <main class="main-container">
      <div class="top-row">
      <div class="image-box main-img">
        <img src="{$bannerSrc}">
      </div>

      <div class="image-box logo-box">
        <div class="logo-placeholder">
            <img src="{$logoSrc}">
        </div>
        <p class="logo-text">{$headlineHtml}</p>
      </div>
      <div class="focus-box">
        <div class="focus-title">Focus Operativo</div>
            <div class="focus-item">
                <img src="{$focusPrimarySrc}" alt="Primary Focus">
                <div><strong>Primario:</strong><br>{$focusPrimaryName}</div>
            </div>
            <div class="focus-item">
                <img src="{$focusSecondarySrc}" alt="Secondary Focus">
                <div><strong>Secondario:</strong><br>{$focusSecondaryName}</div>
            </div>
      </div>
      </div>

      <section class="article">

        <div class="article-body">
          <h1>La Nostra Storia</h1>
          <p>{$historyHtml}</p>
        </div>
        
        <div class="bottom-news">
          <div class="news-item">
            <h4>Manifesto</h4>
            <p>{$manifestoHtml}</p>
          </div>
          <div class="news-item">
            <h4>Regolamento</h4>
            <p>{$charterHtml}</p>
          </div>
        </div>
      </section>
    </main>

  </div>
</div>
HTML;
    }
}
