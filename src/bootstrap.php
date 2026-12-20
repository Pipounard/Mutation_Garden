<?php
declare(strict_types=1);

$src = __DIR__;
require_once $src . '/Game/Locale.php';
require_once $src . '/Game/Rules.php';
require_once $src . '/Game/Market.php';
require_once $src . '/Game/Stats.php';
require_once $src . '/Game/GameState.php';
require_once $src . '/Game/SaveCodec.php';
require_once $src . '/Game/ActionResult.php';
require_once $src . '/Game/Engine.php';
require_once $src . '/Http/StateStore.php';
require_once $src . '/Http/ArrayStateStore.php';
require_once $src . '/Http/SessionStateStore.php';
require_once $src . '/Http/Csrf.php';
require_once $src . '/Http/Boot.php';
require_once $src . '/Http/ApiHandler.php';
require_once $src . '/Http/ApiRequest.php';
require_once $src . '/View/StateView.php';
require_once $src . '/View/shell.php';
unset($src);
