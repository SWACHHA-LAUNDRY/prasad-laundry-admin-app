<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SWACHHA — Install</title>
    <style>
        :root { color-scheme: light dark; --navy:#0B1F3A; --copper:#D4732C; --bg:#F7F9FC; --card:#fff; --muted:#64748b; --ok:#15803d; --bad:#b91c1c; }
        @media (prefers-color-scheme: dark) {
            :root { --bg:#0b1220; --card:#111827; --muted:#94a3b8; }
            body { color:#e5e7eb; }
        }
        body { margin:0; font-family: system-ui, sans-serif; background:var(--bg); min-height:100vh; display:grid; place-items:center; padding:1.5rem; }
        .card { width:min(560px,100%); background:var(--card); border-radius:1rem; padding:1.5rem; box-shadow:0 10px 30px rgba(0,0,0,.08); }
        h1 { margin:0 0 .25rem; font-size:1.35rem; color:var(--navy); }
        @media (prefers-color-scheme: dark) { h1 { color:#fff; } }
        p { margin:.35rem 0; color:var(--muted); font-size:.95rem; }
        ul { margin:.75rem 0 0; padding-left:1.1rem; color:var(--muted); font-size:.9rem; }
        .ok { color:var(--ok); font-weight:600; }
        .bad { color:var(--bad); font-weight:600; }
        label { display:block; font-size:.85rem; font-weight:600; margin:1rem 0 .35rem; }
        input { width:100%; box-sizing:border-box; padding:.7rem .8rem; border:1px solid #cbd5e1; border-radius:.6rem; font-size:1rem; }
        button { margin-top:1rem; width:100%; border:0; border-radius:.7rem; padding:.85rem 1rem; background:var(--copper); color:#fff; font-weight:700; font-size:1rem; cursor:pointer; }
        button:disabled { opacity:.5; cursor:not-allowed; }
        pre { white-space:pre-wrap; background:#0f172a; color:#e2e8f0; padding:.9rem; border-radius:.6rem; font-size:.8rem; overflow:auto; }
        .banner { margin-top:1rem; padding:.8rem; border-radius:.6rem; font-size:.9rem; }
        .banner.ok { background:#dcfce7; color:#14532d; }
        .banner.err { background:#fee2e2; color:#7f1d1d; }
    </style>
</head>
<body>
<main class="card">
    <h1>SWACHHA install</h1>
    <p>Creates database tables + seed data (no SSH). One-time only.</p>

    <ul>
        <li>APP_KEY: <span class="{{ $status['app_key_ok'] ? 'ok' : 'bad' }}">{{ $status['app_key_ok'] ? 'OK' : 'Missing' }}</span></li>
        <li>INSTALL_TOKEN in .env: <span class="{{ $status['install_token_set'] ? 'ok' : 'bad' }}">{{ $status['install_token_set'] ? 'Set' : 'Missing' }}</span></li>
        <li>Database: <span class="{{ $status['database']['connected'] ? 'ok' : 'bad' }}">{{ $status['database']['connected'] ? 'Connected ('.$status['database']['driver'].')' : 'Failed' }}</span></li>
        @if ($status['database']['error'])
            <li class="bad">{{ $status['database']['error'] }}</li>
        @endif
        <li>Tables: <span class="{{ $status['tables_ready'] ? 'ok' : 'bad' }}">{{ $status['tables_ready'] ? 'Ready' : 'Not created yet' }}</span></li>
        <li>Lock: <span class="{{ $status['locked'] ? 'ok' : 'bad' }}">{{ $status['locked'] ? 'Installed (locked)' : 'Open' }}</span></li>
    </ul>

    @if ($message)
        <div class="banner ok"><pre>{{ $message }}</pre></div>
    @endif
    @if ($error)
        <div class="banner err">{{ $error }}</div>
    @endif

    @if ($status['can_install'])
        <form method="post" action="{{ url('/install') }}">
            <label for="token">INSTALL_TOKEN (from .env)</label>
            <input id="token" name="token" type="password" value="{{ $token }}" required autocomplete="off" placeholder="Paste INSTALL_TOKEN">
            <button type="submit">Create tables &amp; seed</button>
        </form>
    @elseif ($status['tables_ready'] || $status['locked'])
        <p class="ok" style="margin-top:1rem">Install already done. Use the Next.js app to log in.</p>
    @else
        <p class="bad" style="margin-top:1rem">Fix APP_KEY, INSTALL_TOKEN, and MySQL in .env, then refresh this page.</p>
    @endif
</main>
</body>
</html>
