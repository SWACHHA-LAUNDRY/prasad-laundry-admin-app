# Swachha Laundry — API (Laravel 12)

**Laravel 12 + Sanctum** backend for the unified React SPA (client, rider, admin). Requires **PHP 8.2+** (developed on **PHP 8.4**).

## Repos to maintain

Keep **two** repositories:

1. **This repo** — API + database only  
2. **`prasad-laundry-web`** — Next.js UI (Tailwind + shadcn-style + Lucide)

Deprecated: `prasad-laundry-client-app` (Vite) and `prasad-laundry-rider-app`.

See `C:\react\prasad-laundry-web\REPOS.md`.

Health: `GET /api/v1/health` (API + DB status).

## Unified Next.js SPA

Frontend: `C:\react\prasad-laundry-web`

| Role | Opens |
|------|--------|
| `client` | `/app` |
| `rider` | `/rider` |
| `super_admin` / `floor_operator` | `/admin` |

- SPA: `http://127.0.0.1:3000/login/`
- API: `http://127.0.0.1:8000/api/v1`
- Admin JSON: `http://127.0.0.1:8000/api/v1/admin/*`

Visiting `http://127.0.0.1:8000/admin` redirects to the SPA admin.

## PHP 8.4 local server

XAMPP Apache may still be PHP 8.1 — use:

```bat
.\scripts\serve84.bat
```

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\setup84.ps1
.\scripts\artisan84.bat migrate
.\scripts\artisan84.bat db:seed
```

## Seeded logins (password: `password`)

- `admin@swachhalaundry.com` — Admin
- `operator@swachhalaundry.com` — Floor operator
- `client@swachhalaundry.com` — Client app
- `rider@swachhalaundry.com` — Rider run sheet

## Hostinger

See [HOSTINGER.md](HOSTINGER.md) — select **PHP 8.4** (or 8.2+) in hPanel. Point the SPA build at your API URL via `VITE_API_BASE_URL`.
