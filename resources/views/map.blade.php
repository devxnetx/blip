<!DOCTYPE html>
<html lang="bg">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.social')
    @include('partials.umami')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sofia+Sans:ital,wght@0,400;0,500;0,600;0,700;1,400&display=swap" rel="stylesheet">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="#1c1b19">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Kostaa">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    @include('partials.icons')
    <link rel="stylesheet" href="{{ asset('vendor/maplibre-gl/5.15.0/maplibre-gl.css') }}?v=5.15.0">
    <style>
        :root {
            --paper: #e7e4de;
            --ink: #1c1b19;
            --muted: #5e5a54;
            --faint: #8a847a;
            --card: #f6f4ef;
            --pin: #c2410c;
            --line: #d9d6d0;
        }

        * { box-sizing: border-box; }

        html, body { height: 100%; margin: 0; }

        body {
            background: var(--line);
            color: var(--ink);
            font-family: "Sofia Sans", sans-serif;
        }

        #map { position: absolute; inset: 0; z-index: 0; background: var(--line); }

        .kostaa-icon { background: none; border: none; }

        .bubble-wrap {
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            align-items: center;
            width: 240px;
            cursor: pointer;
        }

        .bubble-card {
            display: flex;
            flex-direction: column;
            align-items: center;
            max-width: 240px;
        }

        .bubble-card.tail-right { align-items: flex-end; }
        .bubble-card.tail-left { align-items: flex-start; }
        .bubble-card.tail-right .tail { margin-right: 14px; }
        .bubble-card.tail-left .tail { margin-left: 14px; }

        .bubble {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            max-width: 240px;
            background: #fff;
            color: var(--ink);
            border-radius: 14px;
            padding: 4px;
            box-shadow: 0 6px 16px rgba(28, 27, 25, 0.28);
        }

        .bubble-card.is-selected .bubble {
            position: relative;
            box-shadow: 0 6px 16px rgba(28, 27, 25, 0.28), 0 0 0 1.5px #ff8a3d, 0 0 8px 1px rgba(255, 106, 26, 0.7);
        }

        .pin-spark {
            position: absolute;
            z-index: 2;
            pointer-events: none;
        }

        @media (prefers-reduced-motion: reduce) {
            .pin-spark { display: none; }
        }

        .bubble img {
            width: 0;
            height: 0;
            flex: none;
            border-radius: 10px;
            object-fit: cover;
            display: block;
            background: #efece6;
        }

        .bubble .meta {
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            align-items: stretch;
            gap: 1px;
            min-width: 0;
            flex: 1 1 auto;
            align-self: flex-start;
        }

        .bubble span {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            width: 100%;
            max-height: 2.4em;
            min-height: 0;
            flex: 0 0 auto;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.2;
        }

        .bubble small,
        .bubble small.pair i {
            display: block;
            flex: none;
            margin: 0;
            padding: 0;
            color: #5e5a54;
            font-size: 11px;
            font-style: normal;
            font-weight: 600;
            line-height: 1.2;
        }

        .bubble small.soon,
        .bubble small.pair i.soon { color: #dc2626; }

        @media (min-width: 801px) {
            .bubble small.pair {
                display: block;
                width: max-content;
                max-width: 208px;
                overflow: hidden;
                white-space: nowrap;
                text-overflow: ellipsis;
                font-size: 10px;
            }

            .bubble small.pair i {
                display: inline;
                overflow: visible;
                font-size: 10px;
                white-space: nowrap;
                text-overflow: clip;
            }

            .bubble small.pair i + i::before {
                content: "·";
                margin-right: 4px;
                color: #8a847a;
            }

            .bubble.club-bubble small.pair i + i::before { color: var(--muted); }
        }

        .maplibregl-map,
        .bubble,
        .count,
        .fan-stack {
            font-family: "Sofia Sans", sans-serif;
        }

        .tail {
            width: 0;
            height: 0;
            border-left: 7px solid transparent;
            border-right: 7px solid transparent;
            border-top: 8px solid #fff;
            filter: drop-shadow(0 2px 1px rgba(28, 27, 25, 0.28));
        }

        .fan-stack {
            display: flex;
            flex-direction: column;
            align-items: center;
            width: 156px;
            cursor: pointer;
        }

        /* A new pin fades in where it belongs. It never slides in from another place. */
        .is-new > * { animation: pin-in 160ms ease-out; }
        @keyframes pin-in { from { opacity: 0; } }

        /* The exact place of a pin that is inside a group. */
        .pin-dot {
            display: block;
            width: 11px;
            height: 11px;
            border: 2px solid #fff;
            border-radius: 50%;
            background: var(--pin);
            box-shadow: 0 1px 3px rgba(28, 27, 25, 0.45);
        }

        .is-flat { font-size: inherit; line-height: inherit; }
        .is-flat .leaflet-control-attribution { font-size: 11px; }

        @media (prefers-reduced-motion: reduce) {
            .is-new > * { animation: none; }
        }

        .fan {
            position: relative;
            width: 64px;
            height: 58px;
        }

        .fan-caption {
            width: 156px;
            margin-top: 4px;
            display: flex;
            flex-direction: column;
            gap: 1px;
            padding: 4px 6px;
            border-radius: 8px;
            background: #fff;
            box-shadow: 0 3px 8px rgba(28, 27, 25, 0.28);
        }

        .fan-names {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .fan-name {
            display: block;
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;
            color: #1c1b19;
            font-size: 11px;
            font-weight: 600;
            line-height: 14px;
            text-align: center;
        }

        .fan-more {
            display: block;
            margin: 0;
            color: #5e5a54;
            font-size: 10px;
            font-style: normal;
            font-weight: 600;
            line-height: 13px;
            text-align: center;
        }

        .fan .card {
            position: absolute;
            width: 40px;
            height: 48px;
            border: 2px solid #fff;
            border-radius: 3px;
            background: #fff;
            box-shadow: 0 3px 8px rgba(28, 27, 25, 0.32);
            overflow: hidden;
        }

        .fan img,
        .fan .blank {
            width: 100%;
            height: 100%;
            display: block;
            object-fit: cover;
        }

        .fan .blank {
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--ink);
            font-size: 15px;
            font-weight: 700;
        }

        .fan-1 .card { left: 12px; top: 4px; }
        .fan-2 .card:nth-child(1) { left: 4px; top: 6px; z-index: 2; transform: rotate(-7deg); }
        .fan-2 .card:nth-child(2) { left: 18px; top: 4px; z-index: 1; transform: rotate(6deg); }
        .fan-3 .card:nth-child(1) { left: 0; top: 6px; z-index: 3; transform: rotate(-8deg); }
        .fan-3 .card:nth-child(2) { left: 12px; top: 2px; z-index: 2; transform: rotate(-1deg); }
        .fan-3 .card:nth-child(3) { left: 22px; top: 6px; z-index: 1; transform: rotate(8deg); }

        .count {
            height: 46px;
            padding: 0 10px;
            border-radius: 23px;
            background: var(--ink);
            color: var(--card);
            border: 2px solid var(--card);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            cursor: pointer;
        }

        .count.club {
            background: var(--pin);
            color: #fff;
        }

        .bubble.club-bubble {
            background: var(--card);
            color: var(--ink);
            border: 1.5px solid var(--pin);
        }

        .club-card .tail { border-top-color: var(--pin); }

        .club-card.is-selected .club-bubble {
            box-shadow: 0 0 0 2px var(--pin);
        }

        .bubble.club-bubble small,
        .bubble.club-bubble small.pair i { color: var(--muted); }

        #clubs-toggle.on {
            background: var(--ink);
            color: #fff;
        }

        #clubs-toggle-phone { display: none; }

        .bubble.club-bubble small.open,
        .bubble.club-bubble small.pair i.open { color: #1f7a4d; }
        .bubble.club-bubble small.later,
        .bubble.club-bubble small.pair i.later { color: var(--pin); }

        #venue-open.open { color: #1f7a4d; }
        #venue-open.later { color: var(--pin); }

        #venue-open:not([hidden]) + #venue-category:not([hidden])::before {
            content: "·";
            margin-right: 6px;
        }

        .venue-stage {
            position: relative;
        }

        .venue-shift {
            position: absolute;
            top: 50%;
            z-index: 1;
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 17px;
            background: rgba(28, 27, 25, 0.72);
            color: #fff;
            font: inherit;
            font-size: 22px;
            line-height: 1;
            cursor: pointer;
            transform: translateY(-50%);
        }

        #venue-prev { left: 8px; }
        #venue-next { right: 8px; }

        #venue-main {
            border: 0;
            padding: 0;
            background: none;
            cursor: pointer;
            width: 100%;
        }

        #venue-photo {
            width: 100%;
            height: 220px;
            object-fit: cover;
            border-radius: 14px;
            background: var(--line);
            display: block;
        }

        #venue-thumbs {
            display: flex;
            gap: 8px;
            overflow-x: auto;
            margin: 8px 0 14px;
        }

        #venue-thumbs button {
            flex: none;
            border: 2px solid transparent;
            padding: 0;
            border-radius: 10px;
            background: none;
            cursor: pointer;
        }

        #venue-thumbs button.on { border-color: var(--pin); }

        #venue-thumbs img {
            width: 72px;
            height: 54px;
            object-fit: cover;
            border-radius: 8px;
            display: block;
        }

        #venue-lightbox {
            position: fixed;
            inset: 0;
            z-index: 12000;
            display: grid;
            place-items: center;
        }

        #venue-lightbox[hidden] { display: none !important; }

        .venue-lightbox-scrim {
            position: absolute;
            inset: 0;
            border: 0;
            background: rgba(18, 17, 15, 0.9);
            cursor: pointer;
        }

        .venue-lightbox-frame {
            position: relative;
            z-index: 1;
            width: fit-content;
            max-width: min(1100px, calc(100vw - 32px));
            max-height: 82vh;
        }

        #venue-lightbox-photo {
            display: block;
            max-width: min(1100px, calc(100vw - 32px));
            max-height: 82vh;
            object-fit: contain;
            border-radius: 12px;
            background: #111;
        }

        .venue-lightbox-frame .venue-shift {
            background: rgba(255, 255, 255, 0.92);
            color: #1c1b19;
        }

        #venue-lightbox-x {
            position: absolute;
            z-index: 2;
            border: 0;
            border-radius: 999px;
            background: #fff;
            color: #1c1b19;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }

        #venue-lightbox-prev,
        #venue-lightbox-next {
            width: 44px;
            height: 44px;
            font-size: 28px;
        }

        #venue-lightbox-prev { left: 12px; }
        #venue-lightbox-next { right: 12px; }

        #venue-lightbox-x {
            top: 16px;
            right: 16px;
            width: 44px;
            height: 44px;
            font-size: 26px;
        }

        #venue-lightbox-count {
            position: absolute;
            z-index: 2;
            left: 50%;
            bottom: 18px;
            transform: translateX(-50%);
            margin: 0;
            color: #fff;
            font-weight: 700;
        }

        #edges {
            position: fixed;
            inset: 0;
            z-index: 500;
            pointer-events: none;
        }

        .edge-chip {
            position: absolute;
            transform: translate(-50%, -50%);
            display: flex;
            align-items: center;
            gap: 4px;
            height: 40px;
            padding: 0 8px;
            border: 2px solid #fff;
            border-radius: 20px;
            background: #fff;
            color: var(--ink);
            font: inherit;
            font-weight: 700;
            cursor: pointer;
            pointer-events: auto;
            box-shadow: 0 2px 8px rgba(28, 27, 25, 0.28);
        }

        .edge-chip svg {
            width: 18px;
            height: 14px;
            flex: none;
            display: block;
        }

        #panel-message { flex: 1; min-width: 0; }

        #nearby-list .pin-open > span { display: flex; flex-direction: column; min-width: 0; }
        #nearby-list .pin-open small { white-space: nowrap; }

        .home, .hud, .banner, .empty, .panel, .nearby, .toast {
            position: fixed;
            z-index: 600;
        }

        .map-top {
            position: fixed;
            z-index: 600;
            top: 12px;
            left: 16px;
            right: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .top-left, .top-right {
            display: flex;
            align-items: center;
            gap: 8px;
            flex: none;
        }

        .top-right { margin-left: auto; }

        .home {
            position: static;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--ink);
            background: rgba(246, 244, 239, 0.94);
            text-decoration: none;
            font-weight: 700;
            font-size: 22px;
            letter-spacing: -0.04em;
            padding: 6px 12px;
            border-radius: 999px;
            box-shadow: 0 1px 2px rgba(28, 27, 25, 0.22);
        }

        .home img { width: 22px; height: 28px; display: block; }
        .home span { white-space: nowrap; }
        .home i { color: var(--pin); font-style: normal; }

        .hud {
            width: 48px;
            height: 48px;
            border: 0;
            border-radius: 24px;
            background: var(--ink);
            color: var(--card);
            cursor: pointer;
        }

        #locate {
            right: 16px;
            bottom: 24px;
            background: var(--card);
            box-shadow: 0 1px 2px rgba(28, 27, 25, 0.22);
        }

        #open-list { display: none; }

        .locate-simple {
            display: block;
            width: 16px;
            height: 16px;
            margin: 0 auto;
            border: 2px solid var(--ink);
            border-radius: 8px;
        }

        .locate-cross { display: none; }

        .phone-time { display: none; }

        .phone-dock { display: contents; }

        .phone-row { display: none; }

        .sheet-scrim { display: none; }

        .bars { width: 18px; margin: 0 auto; }

        .bars i {
            display: block;
            height: 2px;
            margin: 3px 0;
            border-radius: 1px;
            background: var(--card);
        }

        .banner, .empty {
            top: 64px;
            left: 50%;
            transform: translateX(-50%);
            width: min(420px, calc(100% - 32px));
            border-radius: 12px;
            padding: 12px;
            text-align: center;
        }

        .banner { background: var(--ink); color: var(--card); border: 0; cursor: pointer; }

        .empty {
            background: rgba(246, 244, 239, 0.94);
            pointer-events: none;
        }

        .panel, .nearby {
            top: 16px;
            right: 16px;
            bottom: 16px;
            width: min(380px, calc(100% - 32px));
            background: var(--card);
            border-radius: 22px;
            padding: 20px;
            box-shadow: 0 18px 40px rgba(28, 27, 25, 0.16);
        }

        .panel[hidden],
        .nearby[hidden],
        .relocate[hidden],
        .install[hidden],
        .sheet-scrim[hidden],
        .admin-scrim[hidden],
        .list-menu[hidden],
        #pin-search[hidden],
        #tour[hidden],
        #boot[hidden] {
            display: none !important;
        }

        #boot {
            position: fixed;
            inset: 0;
            z-index: 12000;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff;
            transition: opacity 0.45s ease;
        }

        #boot.is-done { opacity: 0; }

        #map-fallback {
            position: fixed;
            inset: 0;
            z-index: 11000;
            overflow: auto;
            padding: 48px 20px;
            background: var(--card);
            text-align: center;
        }

        #map-fallback[hidden] { display: none; }
        #map-fallback h1 { margin: 0; font-size: 28px; }
        #map-fallback p { max-width: 46ch; margin: 12px auto 0; color: var(--muted); }

        #map-fallback ul {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 10px;
            max-width: 720px;
            margin: 24px auto 0;
            padding: 0;
            list-style: none;
        }

        #map-fallback a {
            display: block;
            padding: 10px 16px;
            border: 1px solid var(--line);
            border-radius: 999px;
            color: var(--pin);
            font-weight: 700;
            text-decoration: none;
        }

        .boot-pin {
            position: relative;
            z-index: 1;
            width: 64px;
            height: 64px;
            margin: 0 auto;
            border-radius: 32px;
            background: var(--pin);
        }

        .boot-pin span {
            position: absolute;
            left: 20px;
            top: 20px;
            width: 24px;
            height: 24px;
            border-radius: 12px;
            background: #fff;
        }

        .boot-pin::after {
            content: "";
            position: absolute;
            left: 20px;
            bottom: -16px;
            width: 24px;
            height: 24px;
            background: var(--pin);
            transform: rotate(45deg);
            z-index: -1;
        }

        .boot-word {
            margin-top: 28px;
            color: var(--ink);
            font-size: 56px;
            font-weight: 700;
            letter-spacing: -0.04em;
            text-align: center;
        }

        .boot-word i { color: var(--pin); font-style: normal; }

        .panel { z-index: 10000; }

        .relocate {
            position: fixed;
            z-index: 10000;
            top: 16px;
            right: calc(16px + min(380px, calc(100% - 32px)) + 12px);
            width: min(380px, calc(100vw - 488px));
            padding: 16px;
            border-radius: 18px;
            background: var(--card);
            box-shadow: 0 18px 40px rgba(28, 27, 25, 0.16);
        }

        .relocate h2 { font-size: 16px; }

        .relocate-city {
            margin: 12px 0 0;
            font-weight: 700;
        }

        .relocate input {
            width: 100%;
            margin-top: 6px;
            border: 0;
            border-radius: 12px;
            background: #fff;
            padding: 12px 14px;
            font: inherit;
            color: var(--ink);
        }

        .pin-head .text-btn { margin-top: 8px; }

        .panel:not([hidden]) {
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        #open-search {
            width: 36px;
            height: 36px;
            padding: 0;
            justify-content: center;
        }

        #open-search svg, #open-search-mobile svg { display: block; }

        #open-search-mobile { display: none; }

        #pin-search {
            position: fixed;
            inset: 0;
            z-index: 11500;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding: 14vh 16px 24px;
        }

        .pin-search-scrim {
            position: absolute;
            inset: 0;
            border: 0;
            padding: 0;
            background: rgba(0, 0, 0, 0.7);
            cursor: pointer;
        }

        .pin-search-box {
            position: relative;
            z-index: 1;
            width: min(584px, 100%);
        }

        .pin-search-logo {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-bottom: 22px;
            color: #fff;
            font-size: 52px;
            font-weight: 700;
            letter-spacing: -0.04em;
            line-height: 1;
        }

        .pin-search-logo img { width: 40px; height: 50px; display: block; }
        .pin-search-logo i { color: var(--pin); font-style: normal; }

        .pin-query-wrap { position: relative; }

        .pin-query-wrap svg {
            position: absolute;
            left: 18px;
            top: 16px;
            color: #8a8478;
            pointer-events: none;
        }

        #pin-query {
            width: 100%;
            height: 52px;
            border: 0;
            border-radius: 26px;
            padding: 0 22px 0 50px;
            background: #fff;
            color: var(--ink);
            font: inherit;
            font-size: 18px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.28);
        }

        #pin-query:focus { outline: 2px solid var(--pin); outline-offset: 2px; }

        #pin-query::-webkit-search-cancel-button { display: none; }

        #pin-search.has-rows #pin-query {
            border-radius: 24px 24px 0 0;
            box-shadow: none;
        }

        #pin-hits {
            background: #fff;
            border-radius: 0 0 24px 24px;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.28);
            max-height: min(420px, 52vh);
            overflow: auto;
        }

        #pin-search:not(.has-rows) #pin-hits { display: none; }

        .pin-hit {
            display: block;
            width: 100%;
            text-align: left;
            border: 0;
            border-top: 1px solid var(--line);
            background: #fff;
            padding: 12px 18px;
            color: var(--ink);
            font: inherit;
            cursor: pointer;
        }

        .pin-hit:hover, .pin-hit:focus { background: #f6f4ef; }

        .pin-hit strong, .pin-hit em, .pin-hit small { display: block; }

        .pin-hit strong { font-size: 16px; font-style: normal; font-weight: 700; }

        .pin-hit em {
            margin-top: 2px;
            color: var(--muted);
            font-size: 14px;
            font-style: normal;
            font-weight: 500;
        }

        .pin-hit small {
            margin-top: 4px;
            color: var(--faint);
            font-size: 13px;
            font-weight: 600;
        }

        .pin-hit .hint-place {
            color: var(--faint);
            font-weight: 600;
        }

        .pin-hit mark,
        mark.hit {
            background: transparent;
            color: var(--pin);
            font-weight: 700;
        }

        .pin-search-empty {
            margin: 0;
            padding: 14px 18px;
            color: var(--muted);
            font-weight: 600;
        }

        #tour {
            position: fixed;
            inset: 0;
            z-index: 13000;
            overflow: hidden;
            pointer-events: none;
        }

        #tour-shield {
            position: absolute;
            inset: 0;
            pointer-events: auto;
        }

        #tour-hole {
            position: absolute;
            border-radius: 18px;
            box-shadow:
                0 0 0 3px #c2410c,
                0 0 18px 4px rgba(194, 65, 12, 0.8),
                0 0 0 9999px rgba(0, 0, 0, 0.4);
            pointer-events: none;
        }

        #tour-card {
            position: absolute;
            width: min(300px, calc(100vw - 24px));
            padding: 16px;
            border-radius: 18px;
            background: var(--card);
            color: var(--ink);
            box-shadow: 0 18px 40px rgba(28, 27, 25, 0.28);
            pointer-events: auto;
        }

        #tour-card p { margin: 0; }

        #tour-count {
            color: var(--faint);
            font-size: 13px;
            font-weight: 700;
        }

        #tour-card h2 {
            margin: 6px 0 0;
            font-size: 18px;
        }

        #tour-text {
            margin-top: 8px;
            font-weight: 600;
            line-height: 1.4;
        }

        #tour-next { margin-top: 14px; }

        .nearby:not([hidden]) {
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .toast {
            z-index: 11000;
            top: 72px;
            left: 50%;
            transform: translateX(-50%);
            width: min(420px, calc(100% - 32px));
            border: 0;
            border-radius: 14px;
            background: var(--ink);
            color: var(--card);
            padding: 12px 14px;
            text-align: left;
            font: inherit;
            cursor: pointer;
        }

        .toast b, .toast span { display: block; }
        .toast span { margin-top: 4px; font-weight: 400; }

        #report-notice {
            position: fixed;
            z-index: 14000;
            top: 72px;
            left: 50%;
            transform: translateX(-50%);
            width: min(420px, calc(100% - 32px));
            border-radius: 14px;
            background: var(--ink);
            color: var(--card);
            padding: 12px 14px;
            text-align: center;
            font-weight: 700;
            pointer-events: none;
        }

        #report-notice[hidden] { display: none; }

        .row { display: flex; align-items: center; justify-content: space-between; gap: 12px; }

        h2 { margin: 0; font-size: 22px; }

        .muted { color: var(--muted); }
        .story {
            margin: 8px 0 0;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.45;
            white-space: pre-wrap;
        }
        .faint { color: var(--faint); }

        .pin-head { flex: none; }

        .pin-head .row { align-items: flex-start; gap: 8px; }

        .pin-head h2 { font-size: 18px; line-height: 1.3; }

        #panel-close, #venue-close {
            flex: none;
            width: 28px;
            height: 28px;
            margin: -2px 0 0;
            padding: 0;
            border: 0;
            background: none;
            color: var(--ink);
            font-size: 22px;
            line-height: 26px;
            cursor: pointer;
        }

        .pin-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: 6px;
            margin: 4px 0 0;
            color: var(--muted);
            font-size: 13px;
            font-weight: 600;
        }

        @media (min-width: 801px) {
            .pin-meta {
                flex-wrap: nowrap;
                min-width: 0;
                font-size: 12px;
            }

            .pin-meta span {
                min-width: 0;
                overflow: hidden;
                white-space: nowrap;
                text-overflow: ellipsis;
            }
        }

        #panel-category:not([hidden]) + #panel-time:not([hidden])::before {
            content: "·";
            margin-right: 6px;
        }

        #panel-time.soon,
        #nearby-list small .soon { color: #dc2626; }

        .pin-split .story { margin: 0; }

        .pin-scroll {
            flex: 1;
            min-height: 0;
            overflow: auto;
            margin-top: 14px;
        }

        .pin-foot {
            flex: none;
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px solid var(--line);
        }

        .pin-foot .share-row { margin-top: 0; }

        .pin-split {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .pin-split:not(:has(img:not([hidden]), .story:not([hidden]))) { display: none; }

        #panel-photo {
            width: 100%;
            height: 200px;
            object-fit: cover;
            border-radius: 14px;
            background: var(--line);
        }

        .reply {
            background: #fff;
            border-radius: 12px;
            padding: 10px 12px;
            margin-bottom: 8px;
        }

        .reply.mine {
            background: #1c1b19;
            color: #f6f4ef;
        }

        .reply.mine time,
        .reply.mine .only { color: #cfcabe; }

        .reply p { margin: 0; }

        .reply time, .reply .only { display: block; margin-top: 4px; color: var(--faint); font-size: 12px; }

        .check {
            display: flex;
            gap: 8px;
            align-items: flex-start;
            margin-top: 10px;
            color: var(--ink);
            font-size: 14px;
        }

        .check input { margin-top: 3px; }

        textarea {
            width: 100%;
            min-height: 72px;
            margin-top: 8px;
            border: 0;
            border-radius: 14px;
            background: #fff;
            padding: 12px 14px;
            font: inherit;
            color: var(--ink);
            resize: vertical;
        }

        .when {
            display: block;
            width: 100%;
            margin-top: 8px;
        }

        label.when {
            color: var(--muted);
            font-size: 13px;
            font-weight: 700;
        }

        input.when {
            border: 0;
            border-radius: 14px;
            background: #fff;
            padding: 12px 14px;
            font: inherit;
            color: var(--ink);
        }

        .when[hidden],
        .filters[hidden],
        .range[hidden] { display: none !important; }

        .range {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 8px;
        }

        .range label.when {
            flex: 1 1 140px;
            margin-top: 0;
        }

        .range .faint {
            flex: 1 1 100%;
            margin: 0;
        }

        .count-line { margin: 4px 0 0; text-align: right; color: var(--faint); font-size: 12px; }

        .primary, .dark {
            width: 100%;
            min-height: 48px;
            margin-top: 12px;
            border: 0;
            border-radius: 14px;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }

        .primary { background: var(--pin); color: var(--card); }
        .primary:disabled { opacity: 0.45; cursor: default; }
        .dark { background: var(--ink); color: var(--card); }
        .dark.danger { background: #c5362b; }

        .text-btn {
            margin-top: 14px;
            padding: 6px 0;
            border: 0;
            background: none;
            color: var(--pin);
            font: inherit;
            font-weight: 600;
            cursor: pointer;
        }

        #report-modal {
            position: fixed;
            inset: 0;
            z-index: 13000;
            display: grid;
            place-items: center;
            padding: 16px;
        }

        #report-modal[hidden] { display: none; }

        #report-scrim {
            position: absolute;
            z-index: 0;
            inset: 0;
            border: 0;
            background: rgba(28, 27, 25, 0.46);
            cursor: pointer;
        }

        #report-dialog {
            position: relative;
            z-index: 1;
            width: min(420px, 100%);
            background: var(--card);
            color: var(--ink);
            border-radius: 18px;
            padding: 20px;
            box-shadow: 0 16px 40px rgba(28, 27, 25, 0.24);
        }

        #report-dialog h2 { margin: 0; font-size: 22px; }
        #report-dialog p { margin: 8px 0 0; color: var(--muted); }

        .report-options {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-top: 16px;
        }

        .report-options button,
        #report-cancel {
            width: 100%;
            min-height: 48px;
            border-radius: 14px;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }

        .report-options button {
            border: 1.5px solid var(--line);
            background: transparent;
            color: var(--ink);
        }

        .report-options button:hover { border-color: var(--pin); color: var(--pin); }

        #report-cancel {
            margin-top: 8px;
            border: 0;
            background: none;
            color: var(--muted);
        }

        #reported {
            align-self: center;
            color: var(--faint);
            font-weight: 700;
        }

        .linkish {
            border: 0;
            background: none;
            color: var(--ink);
            font: inherit;
            font-weight: 600;
            cursor: pointer;
        }

        #radius { width: 100%; margin: 8px 0 12px; accent-color: var(--pin); }

        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin: 0 0 12px;
        }

        #admin-pin-form .kicker {
            margin: 16px 0 8px;
            padding-bottom: 6px;
            border-bottom: 1px solid var(--line);
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
        }

        #admin-pin-form .filters { margin-bottom: 0; }

        #composer-durations[hidden] { display: none !important; }

        .filters button {
            border: 1.5px solid var(--line);
            border-radius: 999px;
            background: transparent;
            color: var(--muted);
            padding: 6px 10px;
            font: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
        }

        .filters button.on {
            border-color: var(--ink);
            background: var(--ink);
            color: var(--card);
        }

        #nearby-list {
            list-style: none;
            margin: 0;
            padding: 0;
            overflow: auto;
            flex: 1;
            min-height: 0;
        }

        .share-row {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 12px;
        }

        .share-row button {
            margin: 0;
            padding: 8px 14px;
            border: 1.5px solid var(--pin);
            border-radius: 999px;
            background: transparent;
            color: var(--pin);
            font: inherit;
            font-size: 14px;
            font-weight: 700;
            line-height: 1.2;
            cursor: pointer;
        }

        .share-row button:hover {
            background: rgba(194, 65, 12, 0.08);
        }

        #nearby-list li {
            display: flex;
            align-items: center;
            gap: 8px;
            border-bottom: 1px solid var(--line);
        }

        #nearby-list .pin-open {
            display: flex;
            gap: 12px;
            align-items: center;
            flex: 1;
            min-width: 0;
            padding: 12px 0;
            border: 0;
            background: none;
            text-align: left;
            font: inherit;
            color: inherit;
            cursor: pointer;
        }

        .more-dots {
            width: 36px;
            height: 36px;
            flex: none;
            border: 0;
            border-radius: 18px;
            background: transparent;
            color: var(--ink);
            font: inherit;
            font-size: 22px;
            font-weight: 700;
            line-height: 1;
            cursor: pointer;
        }

        .list-menu {
            position: fixed;
            z-index: 800;
            display: flex;
            flex-direction: column;
            min-width: 148px;
            padding: 6px;
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 14px;
            box-shadow: 0 10px 24px rgba(28, 27, 25, 0.16);
        }

        .list-menu button {
            border: 0;
            border-radius: 10px;
            background: transparent;
            color: var(--ink);
            padding: 8px 12px;
            font: inherit;
            font-weight: 700;
            text-align: left;
            cursor: pointer;
        }

        .list-menu button:hover { background: rgba(28, 27, 25, 0.06); }
        .list-menu button.danger { color: #dc2626; }
        .list-menu button:disabled { color: var(--faint); cursor: default; }

        #nearby-list img {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            object-fit: cover;
            background: var(--line);
        }

        #nearby-list strong { display: block; }
        #nearby-list .pin-category {
            display: block;
            margin-top: 2px;
            color: var(--muted);
            font-size: 13px;
            font-weight: 600;
        }
        #nearby-list small { color: var(--faint); }

        .maplibregl-ctrl-bottom-left { bottom: 10px; }
        .maplibregl-ctrl-attrib { font-size: 11px; }

        .city-bar {
            flex: 1;
            min-width: 0;
            display: flex;
            gap: 8px;
            padding: 4px 2px 8px;
            overflow-x: auto;
            scrollbar-width: none;
        }

        .city-bar::-webkit-scrollbar { display: none; }

        .city-pill, .city-choice {
            flex: none;
            border: 0;
            border-radius: 999px;
            background: rgba(246, 244, 239, 0.94);
            color: var(--ink);
            font: inherit;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 1px 2px rgba(28, 27, 25, 0.22);
        }

        .city-pill { display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; }

        .city-count { font-weight: 700; opacity: 0.72; }

        #open-cities { background: var(--ink); color: var(--card); }

        #open-cities-mobile { display: none; }

        #open-pins {
            background: var(--pin);
            color: #fff;
        }

        .admin-actions { display: none; }

        #open-unassigned {
            background: var(--ink);
            color: #fff;
        }

        .filter-label {
            margin: 14px 0 8px;
            color: var(--muted);
            font-size: 13px;
            font-weight: 700;
        }

        .filter-scroll {
            overflow: auto;
            flex: 1;
            min-height: 0;
        }

        @media (min-width: 801px) {
            .admin-actions {
                position: fixed;
                z-index: 600;
                right: 76px;
                bottom: 24px;
                display: flex;
                align-items: center;
                gap: 8px;
            }

            .admin-actions .city-pill { height: 48px; }

            #map-filters {
                width: min(320px, calc(50vw - 28px));
            }

            #nearby.split {
                width: min(380px, calc(50vw - 28px));
                right: calc(16px + min(320px, 50vw - 28px) + 12px);
            }
        }

        #unassigned:not([hidden]) { overflow: auto; }

        #unassigned-list {
            list-style: none;
            margin: 16px 0 0;
            padding: 0;
        }

        #unassigned-list button {
            width: 100%;
            text-align: left;
            border: 0;
            border-bottom: 1px solid var(--line);
            background: transparent;
            padding: 12px 0;
            font: inherit;
            color: var(--ink);
            cursor: pointer;
        }

        #unassigned-list button.on strong { color: var(--pin); }

        #unassigned-list strong,
        #unassigned-list small { display: block; }

        #unassigned-list small {
            margin-top: 2px;
            color: var(--faint);
            font-size: 13px;
        }

        #cities-modal { left: 16px; right: auto; }

        #pin-spot { margin: 8px 0 0; font-weight: 700; }

        #city-search {
            width: 100%;
            margin-top: 16px;
            border: 0;
            border-radius: 12px;
            background: #fff;
            padding: 12px 14px;
            font: inherit;
            color: var(--ink);
        }

        #city-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
            overflow: auto;
            margin-top: 16px;
        }

        .city-choice {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 16px;
            text-align: left;
            box-shadow: none;
            background: transparent;
            border-bottom: 1px solid var(--line);
            border-radius: 0;
        }

        .install {
            position: fixed;
            z-index: 700;
            left: 16px;
            right: 16px;
            bottom: 16px;
            background: var(--card);
            color: var(--ink);
            border-radius: 18px;
            padding: 16px;
            box-shadow: 0 18px 40px rgba(28, 27, 25, 0.2);
        }

        .install p { margin: 0 0 12px; }

        .install .row { gap: 8px; }

        .install a, .install button {
            border-radius: 999px;
            padding: 10px 14px;
            font: inherit;
            font-weight: 700;
            text-decoration: none;
        }

        #install-go, .install a {
            background: var(--ink);
            color: var(--card);
            border: 0;
        }

        #install-close {
            background: transparent;
            border: 0;
            color: var(--muted);
        }

        .admin-scrim {
            position: fixed;
            inset: 0;
            z-index: 740;
            border: 0;
            padding: 0;
            background: rgba(28, 27, 25, 0.28);
            cursor: pointer;
        }

        .admin-dock {
            position: fixed;
            z-index: 750;
            top: 50%;
            left: 0;
            display: flex;
            align-items: center;
            transform: translate(-100%, -50%) translateX(44px);
            transition: transform 0.2s ease;
        }

        .admin-dock.is-open { transform: translate(0, -50%); }

        .admin-cog {
            width: 44px;
            height: 64px;
            flex: none;
            display: grid;
            place-items: center;
            border: 0;
            border-radius: 0 14px 14px 0;
            background: var(--pin);
            color: #fff;
            cursor: pointer;
            box-shadow: 2px 8px 18px rgba(28, 27, 25, 0.22);
        }

        .admin-cog svg { width: 22px; height: 22px; display: block; }

        .admin-cog:focus-visible { outline: 2px solid var(--ink); outline-offset: 2px; }

        .admin-menu {
            width: min(280px, calc(100vw - 60px));
            max-height: calc(100vh - 32px);
            overflow: auto;
            display: flex;
            flex-direction: column;
            gap: 4px;
            padding: 14px 12px;
            background: var(--card);
            color: var(--ink);
            border-radius: 0 18px 18px 0;
            box-shadow: 0 18px 40px rgba(28, 27, 25, 0.2);
        }

        .admin-menu .nav-label {
            margin: 14px 12px 2px;
            color: var(--faint);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .admin-menu .nav-label:first-child { margin-top: 0; }

        .admin-menu a,
        .admin-menu button {
            display: flex;
            align-items: center;
            gap: 10px;
            width: 100%;
            border: 0;
            border-radius: 12px;
            background: transparent;
            color: var(--ink);
            font: inherit;
            font-weight: 700;
            text-decoration: none;
            text-align: left;
            padding: 10px 12px;
            cursor: pointer;
        }

        .admin-menu a.on { background: var(--ink); color: var(--card); }
        .admin-menu a.map-link { color: var(--pin); }
        .admin-menu a.on.map-link { color: var(--card); }

        .admin-menu .nav-count {
            margin-left: auto;
            min-width: 20px;
            padding: 1px 6px;
            border-radius: 999px;
            background: var(--pin);
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            text-align: center;
        }

        .admin-menu a.on .nav-count { background: var(--card); color: var(--ink); }

        .admin-menu .icon { width: 18px; height: 18px; flex: none; display: block; }

        .sprite { position: absolute; width: 0; height: 0; overflow: hidden; }

        .admin-foot {
            margin-top: 12px;
            padding-top: 8px;
            border-top: 1px solid var(--line);
        }

        .admin-foot .who {
            display: block;
            padding: 0 12px 4px;
            color: var(--muted);
            font-weight: 700;
        }

        /* Bigger zoom buttons for fingers. */
        @media (pointer: coarse) {
            .maplibregl-ctrl-group button { width: 40px; height: 40px; }
            .is-flat .leaflet-bar a { width: 40px; height: 40px; line-height: 40px; }
        }

        @media (max-width: 800px) {
            #boot { display: none !important; }
            /* The map credit sits on the left, clear of the round buttons. */
            .maplibregl-ctrl-bottom-right,
            .is-flat .leaflet-bottom.leaflet-right { right: auto; left: 0; max-width: calc(100% - 150px); }
            .map-top, .admin-dock, .admin-scrim, #map-filters, .admin-actions { display: none !important; }
            .maplibregl-ctrl-bottom-left { display: none; }
            .panel, .nearby, #cities-modal { left: 0; right: 0; top: 0; bottom: 0; width: auto; border-radius: 0; }

            #panel,
            #venue-panel {
                top: 25%;
                border-radius: 22px 22px 0 0;
                padding-bottom: max(20px, env(safe-area-inset-bottom));
            }

            .sheet-scrim {
                position: fixed;
                inset: 0;
                z-index: 9000;
                display: block;
                border: 0;
                padding: 0;
                background: rgba(28, 27, 25, 0.35);
                cursor: pointer;
            }

            .relocate {
                top: auto;
                right: 12px;
                left: 12px;
                bottom: max(16px, env(safe-area-inset-bottom));
                width: auto;
                z-index: 10001;
            }

            .phone-time {
                position: fixed;
                z-index: 600;
                top: max(8px, env(safe-area-inset-top));
                left: 12px;
                display: flex;
                gap: 8px;
            }

            .phone-time button {
                border: 1px solid rgba(28, 27, 25, 0.16);
                border-radius: 999px;
                background: #fff;
                color: #1c1b19;
                min-height: 36px;
                padding: 0 14px;
                font: inherit;
                font-size: 14px;
                font-weight: 700;
                cursor: pointer;
                box-shadow: 0 3px 6px rgba(0, 0, 0, 0.32);
            }

            .phone-time button.on {
                background: #1c1b19;
                border-color: #1c1b19;
                color: #fff;
            }

            .phone-row {
                display: flex;
                gap: 8px;
                align-items: center;
            }

            #clubs-toggle-phone {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-height: 48px;
                padding: 0 18px;
                border: 1px solid rgba(28, 27, 25, 0.16);
                background: #fff;
                color: #1c1b19;
                font-size: 16px;
                box-shadow: 0 3px 6px rgba(0, 0, 0, 0.32);
            }

            #clubs-toggle-phone.on {
                background: #1c1b19;
                border-color: #1c1b19;
                color: #fff;
            }

            .phone-dock {
                position: fixed;
                z-index: 600;
                right: 16px;
                bottom: max(16px, env(safe-area-inset-bottom));
                display: flex;
                flex-direction: column;
                align-items: flex-end;
                gap: 8px;
            }

            body:has(#install:not([hidden])) .phone-dock { bottom: 156px; }

            #locate, #open-list {
                position: static;
                background: #1c1b19;
                color: #f6f4ef;
                border: 1px solid rgba(28, 27, 25, 0.16);
                box-shadow: 0 3px 6px rgba(0, 0, 0, 0.32);
            }

            #open-list { display: grid; place-items: center; }

            .locate-simple { display: none; }

            .locate-cross {
                display: block;
                position: relative;
                width: 22px;
                height: 22px;
            }

            .locate-cross i {
                position: absolute;
                background: #f6f4ef;
                border-radius: 1px;
            }

            .locate-cross .ring {
                top: 3px;
                left: 3px;
                width: 16px;
                height: 16px;
                border: 2px solid #f6f4ef;
                border-radius: 8px;
                background: transparent;
            }

            .locate-cross .h { top: 10px; left: 0; width: 22px; height: 2px; }
            .locate-cross .v { top: 0; left: 10px; width: 2px; height: 22px; }
            .locate-cross .dot { top: 9px; left: 9px; width: 4px; height: 4px; border-radius: 2px; }

            #open-cities-mobile {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-height: 48px;
                padding: 0 18px;
                border: 1px solid rgba(28, 27, 25, 0.16);
                background: #1c1b19;
                color: #f6f4ef;
                font-size: 16px;
                box-shadow: 0 3px 6px rgba(0, 0, 0, 0.32);
            }

            #open-search-mobile {
                display: grid;
                place-items: center;
                background: #1c1b19;
                color: #f6f4ef;
                border: 1px solid rgba(28, 27, 25, 0.16);
                box-shadow: 0 3px 6px rgba(0, 0, 0, 0.32);
            }
        }
    </style>
</head>
<body @class(['admin' => auth()->check()])>
    <div id="boot">
        <div>
            <div class="boot-pin" aria-hidden="true"><span></span></div>
            <div class="boot-word"><i>KO</i>staa</div>
        </div>
    </div>
    <div id="map"></div>
    <section id="map-fallback" hidden>
        <h1>Картата не може да се покаже</h1>
        <p>Този браузър не успя да зареди картата. Обнови го, включи хардуерното ускорение, или избери град, за да видиш събитията в списък.</p>
        <ul>
            @foreach ($citySlugs as $name => $slug)
                <li><a href="{{ route('pins.city', ['city' => $slug, 'list' => 1]) }}">{{ $name }}</a></li>
            @endforeach
        </ul>
    </section>
    <div id="edges"></div>
    <header class="map-top">
        <div class="top-left">
            <a class="home" href="{{ url('/') }}"><img src="{{ asset('brand/icon.svg') }}" alt="" width="22" height="28"><span><i>KO</i>staa</span></a>
        </div>
        <nav class="city-bar" id="city-bar" aria-label="Градове">
            <button class="city-pill" id="open-cities" type="button">Още</button>
            <button class="city-pill" id="open-search" type="button" aria-label="Търси"><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg></button>
        </nav>
        <div class="top-right">
            {{-- Клубове се връщат, когато слоят е готов.
            <button class="city-pill on" id="clubs-toggle" type="button" aria-pressed="true">Клубове</button>
            --}}
            <button class="city-pill" id="open-pins" type="button">Пинове</button>
        </div>
    </header>
    <div class="phone-time" id="phone-time" role="group" aria-label="Кога">
        <button type="button" data-ahead="4" aria-pressed="false">Тия дни</button>
        <button type="button" data-ahead="10" class="on" aria-pressed="true">10 дни</button>
        <button type="button" data-ahead="all" aria-pressed="false">Всичко</button>
    </div>
    @auth
        @include('partials.admin-dock')
    @endauth
    @auth
        <div class="admin-actions">
            <button class="city-pill" id="open-composer" type="button">Нов пин</button>
            <button class="city-pill" id="open-unassigned" type="button">Без място</button>
        </div>
    @endauth
    <div class="phone-dock">
        <button class="hud" id="locate" type="button" aria-label="Центрирай на моето място"><span class="locate-simple"></span><span class="locate-cross" aria-hidden="true"><i class="ring"></i><i class="h"></i><i class="v"></i><i class="dot"></i></span></button>
        <button class="hud" id="open-list" type="button" aria-label="Пинове наблизо"><span class="bars"><i></i><i></i><i></i></span></button>
        <button class="hud" id="open-search-mobile" type="button" aria-label="Търси"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg></button>
        <div class="phone-row">
            {{-- Клубове се връщат, когато слоят е готов.
            <button class="city-pill" id="clubs-toggle-phone" type="button" aria-pressed="false">Клубове</button>
            --}}
            <button class="city-pill" id="open-cities-mobile" type="button">Градове</button>
        </div>
    </div>
    <div id="pin-search" hidden>
        <button class="pin-search-scrim" id="pin-search-scrim" type="button" aria-label="Затвори търсенето"></button>
        <div class="pin-search-box">
            <div class="pin-search-logo"><img src="{{ asset('brand/icon.svg') }}" alt="" width="40" height="50"><span><i>KO</i>staa</span></div>
            <form id="pin-search-form" role="search">
                <div class="pin-query-wrap">
                    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
                    <input id="pin-query" type="search" maxlength="120" placeholder="Търси събитие" autocomplete="off" enterkeyhint="search" aria-label="Търси събитие">
                </div>
            </form>
            <div id="pin-hits"></div>
        </div>
    </div>
    <div id="tour" hidden>
        <div id="tour-shield"></div>
        <div id="tour-hole"></div>
        <div id="tour-card" role="dialog" aria-modal="true" aria-labelledby="tour-title">
            <p id="tour-count"></p>
            <h2 id="tour-title"></h2>
            <p id="tour-text"></p>
            <button class="primary" id="tour-next" type="button">Напред</button>
        </div>
    </div>
    <button class="toast" id="toast" type="button" hidden></button>
    <p id="report-notice" hidden>Докладът е изпратен.</p>
    <button class="banner" id="banner" type="button" hidden>Картата не успя да зареди пиновете. Опитай пак.</button>
    <p class="empty" id="empty" hidden>Нищо в този изглед.</p>

    <button class="sheet-scrim" id="sheet-scrim" type="button" hidden aria-label="Затвори"></button>

    <aside class="panel" id="venue-panel" hidden>
        <div class="pin-head">
            <div class="row">
                <h2 id="venue-name"></h2>
                <button id="venue-close" type="button" aria-label="Затвори">×</button>
            </div>
            <p class="pin-meta">
                <span id="venue-open" hidden></span>
                <span id="venue-category" hidden></span>
            </p>
            @auth
                <button class="text-btn" id="open-venue-relocate" type="button">Премести</button>
            @endauth
        </div>
        <div class="pin-scroll">
            <div id="venue-photos" hidden>
                <div class="venue-stage">
                    <button id="venue-main" type="button" aria-label="Отвори снимките">
                        <img id="venue-photo" alt="">
                    </button>
                    <button class="venue-shift" id="venue-prev" type="button" aria-label="Предишна снимка">‹</button>
                    <button class="venue-shift" id="venue-next" type="button" aria-label="Следваща снимка">›</button>
                </div>
                <div id="venue-thumbs"></div>
            </div>
            <p class="story" id="venue-description" hidden></p>
            @auth
                <button class="dark danger" id="delete-venue" type="button">Изтрий клуба</button>
            @endauth
        </div>
        <div class="pin-foot">
            <div class="share-row">
                <button id="venue-copy" type="button">Копирай връзката към клуба</button>
                <button id="venue-share" type="button">Сподели</button>
            </div>
            <p class="faint" id="venue-copy-status" hidden></p>
        </div>
    </aside>

    <div id="venue-lightbox" hidden>
        <button class="venue-lightbox-scrim" id="venue-lightbox-close" type="button" aria-label="Затвори снимките"></button>
        <button id="venue-lightbox-x" type="button" aria-label="Затвори">×</button>
        <div class="venue-lightbox-frame">
            <img id="venue-lightbox-photo" alt="">
            <button class="venue-shift" id="venue-lightbox-prev" type="button" aria-label="Предишна снимка">‹</button>
            <button class="venue-shift" id="venue-lightbox-next" type="button" aria-label="Следваща снимка">›</button>
        </div>
        <p id="venue-lightbox-count"></p>
    </div>

    <div id="report-modal" hidden>
        <button id="report-scrim" type="button" aria-label="Затвори"></button>
        <div id="report-dialog" role="dialog" aria-modal="true" aria-labelledby="report-title">
            <h2 id="report-title">Докладвай</h2>
            <p>Пет доклада от различни хора го махат.</p>
            <div class="report-options" id="report-options">
                <button type="button" data-reason="duplicate">Дубликат</button>
                <button type="button" data-reason="offensive">Обидно</button>
                <button type="button" data-reason="abusive">Злоупотреба</button>
                <button type="button" data-reason="wrong_location">Грешно място</button>
                <button type="button" data-reason="wrong_info">Грешна информация</button>
            </div>
            <button id="report-cancel" type="button">Отказ</button>
        </div>
    </div>

    <aside class="panel" id="panel" hidden>
        <div class="pin-head">
            <div class="row">
                <h2 id="panel-message"></h2>
                <button id="panel-close" type="button" aria-label="Затвори">×</button>
            </div>
            <p class="pin-meta">
                <span id="panel-category" hidden></span>
                <span id="panel-time"></span>
            </p>
            @auth
                <button class="text-btn" id="open-relocate" type="button">Премести</button>
            @endauth
        </div>
        <div class="pin-scroll">
            <div class="pin-split">
                <img id="panel-photo" alt="" hidden>
                <p class="story" id="panel-description" hidden></p>
            </div>
            @auth
                <button class="dark" id="ban-device" type="button">Забрани устройството</button>
                <button class="dark danger" id="delete-pin" type="button">Изтрий пина</button>
            @endauth
            <div id="panel-replies"></div>
            <p class="faint" id="panel-reply-error" hidden></p>
            <p id="panel-sent" hidden>Отговорът е изпратен.</p>
            <form id="reply-form">
                <textarea id="reply-text" maxlength="200" placeholder="Имаш право само на 1 отговор"></textarea>
                <label class="check">
                    <input id="reply-private" type="checkbox">
                    <span>Видимо само за автора на пина</span>
                </label>
                <p class="count-line" id="reply-count">0/200</p>
                <button class="primary" id="reply-send" type="submit">Изпрати отговор</button>
                <p class="faint" id="reply-form-error" hidden></p>
            </form>
            <button class="dark" id="remove" type="button">Махни пина</button>
        </div>
        <div class="pin-foot">
            <div class="share-row">
                <button id="copy-link" type="button">Копирай адреса</button>
                <button id="share-link" type="button">Сподели</button>
                <button id="report" type="button">Докладвай</button>
                <span id="reported" hidden>Докладвано</span>
            </div>
            <p class="faint" id="copy-status" hidden></p>
        </div>
    </aside>

    @auth
        <section class="relocate" id="relocate" hidden>
            <div class="row">
                <h2>Премести</h2>
                <button class="linkish" id="relocate-close" type="button">Затвори</button>
            </div>
            <form id="relocate-form">
                <p class="relocate-city" id="relocate-city">Стара Загора,</p>
                <input id="relocate-address" type="text" maxlength="180" placeholder="Улица и номер" autocomplete="off" aria-label="Улица и номер">
                <button class="primary" type="submit">Запиши адреса</button>
                <button class="dark" id="relocate-pick" type="button">Избери на картата</button>
                <p class="faint" id="relocate-error" hidden></p>
            </form>
        </section>
    @endauth

    <section class="nearby" id="nearby" hidden>
        <div class="row">
            <h2>Наблизо</h2>
            <button class="linkish" id="nearby-close" type="button">Затвори</button>
        </div>
        <div id="nearby-tools">
            <p id="radius-label"><b>5 км</b></p>
            <input id="radius" type="range" min="1" max="30" step="1" value="5" aria-label="Радиус в километри">
            <div class="filters" id="category-filters">
                <button type="button" class="on" data-category="">Всички</button>
                @foreach ($listedCategories as $slug => $name)
                    <button type="button" data-category="{{ $slug }}">{{ $name }}</button>
                @endforeach
            </div>
        </div>
        <p class="faint" id="nearby-status"></p>
        <ul id="nearby-list"></ul>
        <div class="list-menu" id="list-menu" hidden>
            <button type="button" data-act="copy" data-label="Копирай адреса">Копирай адреса</button>
            <button type="button" data-act="share">Сподели</button>
            <button type="button" data-act="report">Докладвай</button>
            <button type="button" data-act="reported" hidden disabled>Докладвано</button>
        </div>
    </section>

    <section class="nearby" id="map-filters" hidden>
        <div class="row">
            <h2>Филтри</h2>
            <button class="linkish" id="filters-close" type="button">Затвори</button>
        </div>
        <div class="filter-scroll">
            <div id="filter-mount"></div>
            <p class="filter-label">Време</p>
            <div class="filters" id="desktop-time">
                <button type="button" data-ahead="4">Тия дни</button>
                <button type="button" data-ahead="10" class="on" aria-pressed="true">10 дни</button>
                <button type="button" data-ahead="all">Всичко</button>
            </div>
            <p class="filter-label">Градове</p>
            <div class="filters" id="city-filters">
                <button type="button" class="on" data-city="">Всички</button>
            </div>
        </div>
    </section>

    <section class="nearby" id="cities-modal" hidden>
        <div class="row">
            <h2>Градове</h2>
            <button class="linkish" id="cities-close" type="button">Затвори</button>
        </div>
        <input id="city-search" type="search" placeholder="Търси град" autocomplete="off" aria-label="Търси град">
        <p class="faint" id="city-empty" hidden>Няма такъв град.</p>
        <div id="city-list"></div>
    </section>

    @auth
        <section class="nearby" id="composer" hidden>
            <div class="row">
                <h2>Нов пин</h2>
                <button class="linkish" id="composer-close" type="button">Затвори</button>
            </div>
            <p class="muted">Пиновете от телефона си остават. Този пин се пуска от администратор.</p>
            <form id="admin-pin-form">
                <textarea id="pin-message" maxlength="80" placeholder="Кратко съобщение"></textarea>
                <p class="count-line" id="pin-count">0/80</p>
                <p class="kicker">Категория</p>
                <div class="filters" id="composer-categories">
                    @foreach ($listedCategories as $slug => $name)
                        <button type="button" @class(['on' => $slug === $defaultCategory]) data-category="{{ $slug }}">{{ $name }}</button>
                    @endforeach
                </div>
                <p class="kicker">Кога</p>
                <div class="filters" id="composer-when">
                    <button type="button" class="on" data-when="normal">Сега</button>
                    <button type="button" data-when="upcoming">Предстоящо</button>
                </div>
                <div class="range" id="pin-range" hidden>
                    <label class="when" for="pin-start">От
                        <input class="when" id="pin-start" type="datetime-local">
                    </label>
                    <label class="when" for="pin-end">До
                        <input class="when" id="pin-end" type="datetime-local">
                    </label>
                    <p class="faint">Вижда се веднага. Стои от началото до края.</p>
                </div>
                <div id="composer-durations">
                    <p class="kicker">Продължителност</p>
                    <div class="filters">
                        <button type="button" data-duration="5m">5 мин</button>
                        <button type="button" class="on" data-duration="1h">1 час</button>
                        <button type="button" data-duration="24h">24 часа</button>
                    </div>
                </div>
                <input id="pin-category" type="hidden" value="{{ $defaultCategory }}">
                <input id="pin-kind" type="hidden" value="normal">
                <input id="pin-duration" type="hidden" value="1h">
                <input id="pin-lat" type="hidden">
                <input id="pin-lng" type="hidden">
                <p id="pin-spot">Няма избрано място.</p>
                <button class="dark" id="pick-spot" type="button">Избери на картата</button>
                <button class="primary" id="pin-send" type="submit">Пусни пин</button>
                <p class="faint" id="pin-error" hidden></p>
            </form>
        </section>

        <section class="nearby" id="unassigned" hidden>
            <div class="row">
                <h2>Без място</h2>
                <button class="linkish" id="unassigned-close" type="button">Затвори</button>
            </div>
            <p class="muted" id="unassigned-hint">Избери събитие, после кликни върху картата.</p>
            <ul id="unassigned-list"></ul>
            <p class="faint" id="unassigned-error" hidden></p>
        </section>
    @endauth

    {{-- Phone app suggestion is off for now. Uncomment this block later.
    <aside class="install" id="install" hidden>
        @if (config('blip.app_store_url') || config('blip.play_store_url'))
            <p>Има приложение за телефона. Може и да добавиш тази страница на началния екран.</p>
            <div class="row">
                @if (config('blip.app_store_url'))
                    <a href="{{ config('blip.app_store_url') }}" rel="noopener">Expo за iPhone</a>
                @endif
                @if (config('blip.play_store_url'))
                    <a href="{{ config('blip.play_store_url') }}" rel="noopener">APK за Android</a>
                @endif
            </div>
        @else
            <p>Добави Kostaa на началния екран и я отваряй като приложение.</p>
        @endif
        <p class="faint" id="install-hint" hidden>На iPhone: бутонът Сподели, после „Добави към началния екран“.</p>
        <div class="row">
            <button id="install-go" type="button">Добави</button>
            <button id="install-close" type="button">Не сега</button>
        </div>
    </aside>
    --}}

    <script>window.KOSTAA_CATEGORIES = @json($categories, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);</script>
    <script>window.KOSTAA_CITY_SLUGS = @json($citySlugs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);</script>
    @include('partials.map-engine')
    <script src="{{ asset('map-pins.js') }}?v={{ filemtime(public_path('map-pins.js')) }}"></script>
    <script src="{{ asset('map.js') }}?v={{ filemtime(public_path('map.js')) }}"></script>
</body>
</html>
