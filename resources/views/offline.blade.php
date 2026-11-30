<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Offline &mdash; CoreArr</title>
    <x-layouts.pwa-head />
    <style>
        :root { color-scheme: dark; }
        body { margin: 0; min-height: 100dvh; display: grid; place-items: center; font-family: Inter, ui-sans-serif, system-ui, sans-serif; background: radial-gradient(ellipse at top, #0c2a3d 0%, #06080F 60%); color: #E8ECF4; padding: 24px; box-sizing: border-box; }
        .box { max-width: 380px; text-align: center; }
        img { width: 72px; height: 72px; filter: drop-shadow(0 10px 30px rgba(56, 189, 248, .45)); }
        h1 { font-size: 24px; margin: 24px 0 8px; letter-spacing: -.02em; }
        p { color: #8E99AD; line-height: 1.6; margin: 0 0 28px; }
        button { border: 0; border-radius: 14px; padding: 12px 22px; font-weight: 700; font-size: 14px; color: #04111D; background: linear-gradient(135deg, #38BDF8, #2DD4BF); cursor: pointer; }
    </style>
</head>
<body>
    <div class="box">
        <img src="/assets/logo/logo.svg" alt="CoreArr">
        <h1>You're offline · Hors ligne</h1>
        <p>CoreArr can't reach your server right now. Check your connection and try again.<br>Impossible de joindre votre serveur pour le moment.</p>
        <button type="button" onclick="location.reload()">Retry · Réessayer</button>
    </div>
</body>
</html>
