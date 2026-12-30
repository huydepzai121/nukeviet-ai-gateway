<?php

/**
 * NukeViet AI Gateway
 * @version 5.x
 * @license GNU/AGPL version 3, chuyển từ New API (https://github.com/QuantumNous/new-api) qua blood-api-gateway và đã sửa cho NukeViet
 */

declare(strict_types=1);

namespace NukeViet\Module\aigateway\Console;

if (!defined('NV_MAINFILE')) {
    exit('Stop!!!');
}

/**
 * Trang HTML chứa giao diện console, phần còn lại do console.wasm vẽ
 */
final class Shell
{
    private const QUERY = ['vendor', 'period', 'code', 'state', 'error', 'error_description', 'email', 'token', 'show_history', 'kind'];

    public static function page(App $app): Reply
    {
        global $nv_Lang;

        $assets = NV_BASE_SITEURL . 'assets/aigateway/console';
        $version = trim((string) @file_get_contents(NV_ROOTDIR . '/assets/aigateway/console/version.txt'));
        $title = htmlspecialchars($app->options->get('SystemName'), ENT_QUOTES);
        $logo = $app->options->get('Logo');
        $icon = preg_match('#^(https?://|/)#', $logo) ? htmlspecialchars($logo, ENT_QUOTES) : $assets . '/favicon.ico?v=' . $version;
        $settings = json_encode([
            'base' => $app->base,
            'site' => NV_BASE_SITEURL,
            'assets' => $assets,
            'version' => $version,
            'captcha' => NV_BASE_SITEURL . 'sload.php?scaptcha=captcha',
            'text' => ['cancel' => $nv_Lang->getGlobal('cancel'), 'go' => $nv_Lang->getGlobal('confirm'), 'again' => $nv_Lang->getGlobal('captcharefresh')]
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $query = json_encode(self::QUERY);

        $html = <<<HTML
            <!doctype html>
            <html lang="en" dir="ltr" class="font-inter light">
            <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <meta name="description" content="Unified AI API gateway and admin dashboard. A modified version of New API, rewritten in Blood.">
            <meta name="theme-color" content="#fff">
            <meta name="robots" content="noindex">
            <title>{$title}</title>
            <link rel="icon" href="{$icon}">
            <link rel="stylesheet" href="{$assets}/static/css/new-api.css?v={$version}">
            <link rel="stylesheet" href="{$assets}/static/css/sonner.css?v={$version}">
            <link rel="stylesheet" href="{$assets}/static/css/console.css?v={$version}">
            <script>window.AIGW = {$settings};</script>
            <script src="{$assets}/shim.js?v={$version}"></script>
            </head>
            <body data-theme-font="system" data-theme-content-layout="full">
            <div id="root" data-bw-island="console" data-bw-src="{$assets}/console.wasm?v={$version}" data-bw-on="load" data-bw-mode="mount"></div>
            <noscript>This console needs JavaScript and WebAssembly.</noscript>
            <script>
            (() => {
              const query = new URLSearchParams(location.search);
              let aff = query.get("aff") || "";
              try { if (aff) localStorage.setItem("aff", aff); else aff = localStorage.getItem("aff") || ""; } catch {}
              const state = new URLSearchParams({ path: aigwPath(location.pathname), search: query.get("search") || "" });
              for (const name of {$query}) if (query.get(name)) state.set(name, query.get(name));
              state.set("origin", location.origin + AIGW.base);
              if (innerWidth < 640) state.set("narrow", "1");
              if (matchMedia("(prefers-reduced-motion: reduce)").matches) state.set("still", "1");
              state.set("aff", aff);
              state.set("lang", navigator.language);
              document.getElementById("root").setAttribute("data-bw-state", state.toString().replaceAll("+", "%20"));
            })();
            </script>
            <script src="{$assets}/stream.js?v={$version}"></script>
            <script type="module" src="{$assets}/blood-dom.min.js?v={$version}"></script>
            </body>
            </html>
            HTML;

        return (new Reply(200, $html, 'text/html; charset=utf-8'))
            ->with('X-Frame-Options', 'SAMEORIGIN')
            ->with('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
