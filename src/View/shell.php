<?php
declare(strict_types=1);

namespace View;

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function errorPage(string $title, string $msg): string
{
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>' . e($title)
        . '</title><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . '<link rel="stylesheet" href="css/base.css"></head><body><main class="error-page"><h1>' . e($title)
        . '</h1><p>' . e($msg) . '</p></main></body></html>';
}

function shell(string $csrf): string
{
    $c = e($csrf);
    return <<<HTML
<!doctype html>
<html lang="en" data-theme="meadow">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{$c}">
<title>Mutation Garden</title>
<script src="js/boot-prefs.js"></script>
<link rel="stylesheet" href="css/themes.css">
<link rel="stylesheet" href="css/base.css">
<link rel="stylesheet" href="css/layout.css">
<link rel="stylesheet" href="css/resources.css">
<link rel="stylesheet" href="css/garden.css">
<link rel="stylesheet" href="css/shop.css">
<link rel="stylesheet" href="css/options.css">
<link rel="stylesheet" href="css/market.css">
<link rel="stylesheet" href="css/stats.css">
</head>
<body>
<div id="banner" class="banner" role="alert" hidden></div>
<div class="bench">
  <section id="panel-garden" class="bench-left" aria-label="Garden" data-i18n-aria="garden">
    <div class="register" role="region" aria-label="Resources" data-i18n-aria="registerLabel">
      <span class="register-brand" data-i18n="appName">Mutation Garden</span>
      <div class="res" id="header-stats"></div>
    </div>
    <div id="garden"></div>
  </section>
  <section class="notebook">
    <nav class="tabs" role="tablist" aria-label="Sections" data-i18n-aria="tabsLabel">
      <button type="button" role="tab" id="tab-shop" aria-controls="panel-shop" aria-selected="true" data-tab="shop"><svg class="tab-icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M8 1l6.5 6.5H11V15H5V7.5H1.5z"/></svg><span class="tab-text" data-i18n="upgrades">Upgrades</span></button>
      <button type="button" role="tab" id="tab-blueprints" aria-controls="panel-blueprints" aria-selected="false" data-tab="blueprints"><svg class="tab-icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path class="line" d="M2 2h12v12H2zM2 6h12M2 10h12M6 2v12M10 2v12"/></svg><span class="tab-text" data-i18n="tabBlueprints">Blueprints</span></button>
      <button type="button" role="tab" id="tab-market" aria-controls="panel-market" aria-selected="false" aria-disabled="true" disabled hidden data-tab="market"><svg class="tab-icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M2.5 2h11L15.5 7H.5z"/><path class="line" d="M2.5 8v6h11V8M6 14v-3.5h4V14"/></svg><span class="tab-text" data-i18n="tabMarket">Golden Market</span></button>
      <button type="button" role="tab" id="tab-stats" aria-controls="panel-stats" aria-selected="false" data-tab="stats"><svg class="tab-icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M1.5 9h3.5v5.5H1.5zM6.25 5h3.5v9.5h-3.5zM11 1.5h3.5v13H11z"/></svg><span class="tab-text" data-i18n="tabStats">Statistics</span></button>
      <button type="button" role="tab" id="tab-options" aria-controls="panel-options" aria-selected="false" data-tab="options"><svg class="tab-icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path class="line" d="M1 4h14M1 8h14M1 12h14"/><path d="M4 2h3v4H4zM9 6h3v4H9zM3 10h3v4H3z"/></svg><span class="tab-text" data-i18n="tabOptions">Options</span></button>
    </nav>
    <div class="notebook-page">
      <section id="panel-shop" role="tabpanel" aria-labelledby="tab-shop">
        <div id="shop"></div>
      </section>
      <section id="panel-blueprints" role="tabpanel" aria-labelledby="tab-blueprints" hidden>
        <div id="blueprints"></div>
      </section>
      <section id="panel-stats" role="tabpanel" aria-labelledby="tab-stats" hidden>
        <div id="stats"></div>
      </section>
      <section id="panel-options" role="tabpanel" aria-labelledby="tab-options" hidden>
        <div id="options"></div>
      </section>
      <section id="panel-market" role="tabpanel" aria-labelledby="tab-market" hidden>
        <div id="market"></div>
      </section>
    </div>
  </section>
</div>
<div id="ctx-menu" class="ctx-menu" role="menu" hidden></div>
<div id="toast" class="toast" role="status" aria-live="polite"></div>
<dialog id="confirm-dialog" aria-labelledby="dlg-title" aria-describedby="dlg-body"></dialog>
<noscript><p class="banner">JavaScript is required to play.</p></noscript>
<script type="module" src="js/main.js"></script>
</body>
</html>
HTML;
}
