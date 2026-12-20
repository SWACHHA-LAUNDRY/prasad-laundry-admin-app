<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign in — SWACHHA Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Outfit:wght@700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --sw-navy: #0B1F3A;
            --sw-copper: #D4732C;
            --sw-water: #7EC8E3;
            --sw-bg: #F7F9FC;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            font-family: 'DM Sans', system-ui, sans-serif;
            background:
                radial-gradient(800px 400px at 10% 10%, rgba(126,200,227,.25), transparent 50%),
                linear-gradient(155deg, #071526 0%, #0B1F3A 42%, #F3F6FB 42%);
            color: var(--sw-navy);
        }
        .wrap {
            width: min(920px, 94vw);
            display: grid;
            grid-template-columns: 1.05fr 0.95fr;
            gap: 1.5rem;
            align-items: stretch;
        }
        .hero {
            color: #fff;
            padding: 2rem 1.25rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .hero img {
            width: 72px; height: 72px; border-radius: 18px; object-fit: cover;
            border: 1px solid rgba(255,255,255,.2); margin-bottom: 1.1rem;
        }
        .hero h1 {
            margin: 0;
            font-family: 'Outfit', sans-serif;
            font-size: clamp(2rem, 4vw, 2.6rem);
            letter-spacing: .04em;
        }
        .hero h1 span { color: var(--sw-copper); display: block; font-size: .45em; letter-spacing: .08em; margin-top: .35rem; }
        .hero p { margin: 1rem 0 0; max-width: 34ch; color: #c7d6e8; line-height: 1.55; }
        .box {
            background: #fff;
            border-radius: 22px;
            padding: 1.75rem 1.5rem;
            box-shadow: 0 24px 60px rgba(0,0,0,.18);
            border: 1px solid rgba(255,255,255,.5);
        }
        .box h2 { margin: 0 0 .25rem; font-family: 'Outfit', sans-serif; font-size: 1.45rem; }
        .box .sub { margin: 0 0 1.25rem; color: #64748b; font-size: .92rem; }
        label { display: block; font-size: .8rem; font-weight: 600; color: #64748b; margin-bottom: .35rem; }
        input {
            width: 100%;
            padding: .75rem .85rem;
            margin-bottom: 1rem;
            border: 1px solid #e4ebf3;
            border-radius: 12px;
            font: inherit;
            min-height: 48px;
        }
        input:focus { outline: none; border-color: var(--sw-water); box-shadow: 0 0 0 3px rgba(126,200,227,.25); }
        button {
            width: 100%;
            background: var(--sw-copper);
            color: #fff;
            border: 0;
            border-radius: 12px;
            padding: .85rem;
            font-weight: 700;
            font: inherit;
            cursor: pointer;
            min-height: 48px;
        }
        button:hover { filter: brightness(1.05); }
        button.is-loading { color: transparent; pointer-events: none; position: relative; }
        button.is-loading::after {
            content: ''; position: absolute; inset: 0; margin: auto;
            width: 18px; height: 18px; border-radius: 50%;
            border: 2px solid rgba(255,255,255,.35); border-top-color: #fff;
            animation: spin .7s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        .err { color: #b91c1c; font-size: .9rem; margin-bottom: .75rem; background: #fef2f2; padding: .65rem .8rem; border-radius: 10px; }
        @media (max-width: 800px) {
            .wrap { grid-template-columns: 1fr; }
            .hero { padding: 1.5rem 0.5rem 0; text-align: center; align-items: center; }
            .hero p { margin-left: auto; margin-right: auto; }
        }
    </style>
</head>
<body>
<div class="wrap">
    <div class="hero">
        <img src="{{ asset('logo.jpg') }}" alt="SWACHHA" onerror="this.style.display='none'">
        <h1>SWACHHA<span>LAUNDRY OPERATIONS</span></h1>
        <p>Manage masters, plant queues, labour pay, and customer orders from one professional control panel.</p>
    </div>
    <div class="box">
        <h2>Admin sign in</h2>
        <p class="sub">Use your staff credentials to continue</p>
        @foreach($errors->all() as $error)
            <div class="err">{{ $error }}</div>
        @endforeach
        <form method="POST" action="{{ route('admin.login.submit') }}">
            @csrf
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email', 'admin@swachhalaundry.com') }}" required autofocus>
            <label for="password">Password</label>
            <input id="password" type="password" name="password" value="password" required>
            <button type="submit">Sign in to Admin</button>
        </form>
    </div>
</div>
<script>
document.querySelector('form')?.addEventListener('submit', function (e) {
  const btn = e.target.querySelector('button[type="submit"]');
  if (btn) { btn.classList.add('is-loading'); btn.disabled = true; }
});
</script>
</body>
</html>
