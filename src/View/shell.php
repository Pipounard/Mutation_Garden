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
<link rel="stylesheet" href="css/garden.css">
<link rel="stylesheet" href="css/shop.css">
<link rel="stylesheet" href="css/options.css">
<link rel="stylesheet" href="css/market.css">
</head>
<body>
<div id="banner" class="banner" role="alert" hidden></div>
<div class="bench">
  <section id="panel-garden" class="bench-left" aria-label="Garden" data-i18n-aria="garden">
    <div class="register" role="region" aria-label="Cash register" data-i18n-aria="registerLabel">
      <div class="register-top">
        <span class="register-brand" data-i18n="appName">Mutation Garden</span>
        <div class="register-stats" id="header-stats" aria-live="polite"></div>
      </div>
    </div>
    <div id="garden"></div>
  </section>
  <section class="notebook">
    <nav class="tabs" role="tablist" aria-label="Sections" data-i18n-aria="tabsLabel">
      <button type="button" role="tab" id="tab-shop" aria-controls="panel-shop" aria-selected="true" data-tab="shop" data-i18n="upgrades">Upgrades</button>
      <button type="button" role="tab" id="tab-blueprints" aria-controls="panel-blueprints" aria-selected="false" data-tab="blueprints" data-i18n="tabBlueprints">Blueprints</button>
      <button type="button" role="tab" id="tab-options" aria-controls="panel-options" aria-selected="false" data-tab="options" data-i18n="tabOptions">Options</button>
      <button type="button" role="tab" id="tab-market" aria-controls="panel-market" aria-selected="false" aria-disabled="true" disabled data-tab="market" data-i18n="tabMarket">Golden Market</button>
    </nav>
    <div class="notebook-page">
      <section id="panel-shop" role="tabpanel" aria-labelledby="tab-shop">
        <div id="shop"></div>
      </section>
      <section id="panel-blueprints" role="tabpanel" aria-labelledby="tab-blueprints" hidden>
        <div id="blueprints"></div>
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
