<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f4f33">
    <meta name="robots" content="noindex">
    <title>Tidak ada koneksi — Layanan Mandiri</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; min-height: 100dvh; display: grid; place-items: center;
            padding: max(24px, env(safe-area-inset-top)) 20px max(24px, env(safe-area-inset-bottom));
            background: #f2f5f1; color: #2f3d35;
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
        }
        .kartu { width: 100%; max-width: 380px; background: #fff; border: 1px solid #dde5de; border-radius: 20px; padding: 28px 24px; text-align: center; box-shadow: 0 6px 24px -14px rgb(21 36 28 / .3); }
        img { width: 64px; height: 64px; border-radius: 16px; }
        h1 { font-size: 20px; color: #15241c; margin: 16px 0 8px; }
        p { margin: 0 0 20px; line-height: 1.55; color: #5f6f66; font-size: 15px; }
        button { width: 100%; min-height: 48px; border: 0; border-radius: 12px; background: #166b45; color: #fff; font: inherit; font-weight: 700; font-size: 16px; cursor: pointer; }
        button:active { background: #0f4f33; }
    </style>
</head>

<body>
    <main class="kartu">
        <img src="{{ $logo }}" alt="">
        <h1>Tidak ada koneksi internet</h1>
        <p>Layanan Mandiri {{ $sebut }} {{ $desa?->nama_desa }} butuh internet. Periksa sinyal atau data seluler Anda, lalu coba lagi.</p>
        <button type="button" onclick="location.reload()">Coba lagi</button>
    </main>
</body>

</html>
