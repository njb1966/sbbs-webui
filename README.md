# sbbs-webui

A retro-modern web frontend for [Synchronet BBS](https://www.synchro.net/). Gives your BBS a browser-accessible interface while keeping Synchronet as the single source of truth for users, messages, and authentication.

## What This Is

A PHP web application that communicates with Synchronet's built-in web server via custom SSJS (Server-Side JavaScript) API endpoints. Users can browse message boards, post messages, send private mail, register accounts, and more — all through a web browser, with the same identity they use on telnet/SSH.

**Live example:** [bbs.digilogbbs.com](https://bbs.digilogbbs.com)

## Architecture

```
Browser  -->  Apache (HTTPS)  -->  PHP Frontend  -->  Synchronet Web Server (localhost:8080)
                                                          |
                                                      SSJS API endpoints
                                                          |
                                                      Synchronet BBS engine
                                                          |
Telnet/SSH clients  <-----------------------------------+
```

- **PHP Frontend** (`web/`) — Retro-themed interface with ANSI-inspired colors and CRT effects
- **SSJS API** (`sbbs/web/root/api/`) — Custom JSON endpoints running on Synchronet's web server
- **Synchronet** handles all user accounts, message bases, and authentication

## Features

- Browse message areas and threaded discussions
- Post and reply with quoting
- Private mail (inbox, read, send)
- User registration with email verification (SendGrid)
- Message search across sub-boards
- User avatars
- Who's online display
- Anti-bot protections (honeypot, challenge questions, rate limiting)
- CSRF protection, security headers, input sanitization

## Prerequisites

- **Debian 12** (or compatible Linux)
- **Apache** with `mod_rewrite` and `mod_headers`
- **PHP 8.2+** with `php-curl`
- **Build tools** for Synchronet (`build-essential`, `libncursesw5-dev`, etc.)
- **SendGrid account** (free tier works) for email verification

## Quick Start

### 1. Clone and Build

```bash
git clone https://github.com/YOUR_USER/sbbs-webui.git
cd sbbs-webui
bash install/setup_synchronet.sh
```

The setup script clones and builds Synchronet from source. First build takes 10-20 minutes.

### 2. Configure Synchronet

Run `scfg` (Synchronet's ncurses configuration tool) to set up your BBS:

```bash
export SBBSCTRL=/path/to/sbbs-webui/sbbs/ctrl
./sbbs/exec/scfg
```

At minimum:
- Set your BBS name (`System > BBS Name`)
- Create a message group (e.g., "Main")
- Add sub-boards (e.g., General, Tech, Creative)
- Set `post_ars LEVEL 60` on each sub-board (requires email verification to post)

### 3. Set Up API Key

Generate a random API key and put the **same key** in both places:

```bash
# Generate a key
openssl rand -hex 32

# SSJS side
cp sbbs/ctrl/api_config.ini.example sbbs/ctrl/api_config.ini
nano sbbs/ctrl/api_config.ini

# PHP side
cp web/.env.example web/.env
nano web/.env
```

### 4. Configure the Web Frontend

Edit `web/.env` with your settings:

```env
SITE_NAME=My BBS
TIMEZONE=America/New_York
API_KEY=your-generated-key
SENDGRID_API_KEY=your-sendgrid-key
MAIL_FROM=noreply@yourdomain.com
MAIL_FROM_NAME=My BBS
VERIFY_BASE_URL=https://yourdomain.com/verify
```

### 5. Set Up Apache

Point an Apache vhost at the `web/` directory. Example:

```apache
<VirtualHost *:443>
    ServerName bbs.yourdomain.com
    DocumentRoot /path/to/sbbs-webui/web

    <Directory /path/to/sbbs-webui/web>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

Enable required modules:

```bash
a2enmod rewrite headers
systemctl reload apache2
```

### 6. Start Synchronet

```bash
export SBBSCTRL=/path/to/sbbs-webui/sbbs/ctrl
./sbbs/exec/sbbs
```

Or use the included systemd service:

```bash
# Edit install/sbbs.service with your paths, then:
sudo cp install/sbbs.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now sbbs
```

### 7. Create Your Sysop Account

Telnet to your BBS and create the first account — it automatically becomes the sysop (user #1):

```bash
telnet localhost 2323
```

### 8. Verify

```bash
# Test the API
curl http://localhost:8080/api/areas.ssjs

# Test the web frontend
curl -I https://yourdomain.com/
```

## VPS Deployment

For a fresh Debian VPS, the automated deploy script handles everything:

```bash
# Edit the configuration variables at the top first!
sudo bash install/deploy_vps.sh
```

This installs dependencies, builds Synchronet, deploys the PHP frontend, and sets up the systemd service. You still need to manually configure `scfg`, API keys, and `.env`.

## Project Structure

```
sbbs-webui/
├── sbbs/web/root/api/       # SSJS API endpoints (13 files)
├── web/                     # PHP web frontend
│   ├── includes/            # Core PHP (ApiClient, config, helpers, Mailer)
│   ├── pages/               # Page controllers (15 pages)
│   ├── templates/           # Shared templates (header, footer, sidebar)
│   ├── assets/              # CSS and JavaScript
│   ├── .env.example         # Environment template
│   └── .htaccess            # Routing + security headers
├── install/                 # Setup and deployment scripts
│   ├── setup_synchronet.sh  # Build Synchronet from source
│   ├── deploy_vps.sh        # Full VPS deployment
│   └── sbbs.service         # systemd service template
└── WORKFLOW.md              # Architecture & design documentation
```

## API Endpoints

| Endpoint | Method | Description |
|---|---|---|
| `/api/auth.ssjs` | POST | User authentication |
| `/api/register.ssjs` | POST | New user registration |
| `/api/verify.ssjs` | GET | Email verification |
| `/api/areas.ssjs` | GET | List message groups and sub-boards |
| `/api/threads.ssjs` | GET | Thread listing for a sub-board |
| `/api/thread_msgs.ssjs` | GET | Messages in a thread (paginated) |
| `/api/post.ssjs` | POST | Post a new message or reply |
| `/api/quote.ssjs` | GET | Fetch a single message for quoting |
| `/api/search.ssjs` | GET | Search messages across sub-boards |
| `/api/mail.ssjs` | POST | Private mail operations |
| `/api/profile.ssjs` | GET | User profile data |
| `/api/settings.ssjs` | POST | User settings (email, password) |
| `/api/avatars.ssjs` | GET/POST | Avatar management |
| `/api/whoonline.ssjs` | GET | Who's online |

All POST endpoints require an `X-API-Key` header.

## Customization

- **Theme:** Edit `web/assets/css/style.css` — the default is a dark retro theme with scanline effects
- **Sidebar:** Edit `web/templates/sidebar.php` — add your own links, networks, etc.
- **Footer:** Edit `web/templates/footer.php`
- **Logo:** Replace the text logo in `web/templates/header.php` with an `<img>` tag pointing to your logo
- **Site name:** Set `SITE_NAME` in `.env`

## Important Notes

- **Synchronet's web server must be on localhost.** The PHP frontend talks to it over `http://localhost:8080`. Never expose port 8080 publicly.
- **The API key** secures POST endpoints. Generate a strong random key and keep it secret.
- **Email verification** uses SendGrid's free Web API. You need a SendGrid account and verified sender.
- **`scfg` is interactive** — it cannot be scripted. You must configure message areas manually.
- **First build** compiles Synchronet's vendored SpiderMonkey and cryptlib. Do NOT install `libmozjs-78-dev` — it conflicts.
- **Use `libncursesw5-dev`** (wide-char variant), not `libncurses-dev`.

## Security

- API key authentication on all POST endpoints
- CSRF tokens on all forms
- Rate limiting on login (5/15min) and registration (3/hr)
- Honeypot fields + challenge questions for bot prevention
- Email verification required before posting (level 60+ gate)
- Security headers: CSP, X-Frame-Options, nosniff, XSS-Protection
- CP437/UTF-8 sanitization for network messages (DOVE-Net, etc.)
- `.env` and `api_config.ini` protected from web access and gitignored

## License

MIT License. See [LICENSE](LICENSE) for details.
