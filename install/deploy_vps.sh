#!/usr/bin/env bash
#
# deploy_vps.sh — Deploy Synchronet BBS + Web UI to a fresh Debian VPS
#
# Prerequisites:
#   - Debian 12 with LAMP already running
#   - Apache vhost configured for your domain
#   - DNS A record pointing to the server
#   - Run as root or with sudo
#
# Usage:
#   bash deploy_vps.sh
#
# What this script does:
#   1. Installs all system dependencies (build tools, PHP, etc.)
#   2. Creates a 'sbbs' service user
#   3. Clones the project repo from GitHub
#   4. Builds Synchronet from source (~10-20 min first build)
#   5. Deploys PHP frontend to the configured web docroot
#   6. Creates .env from template (you fill in secrets)
#   7. Creates api_config.ini from template (you fill in API key)
#   8. Installs and enables systemd service
#   9. Configures sbbs.ini for production
#
set -euo pipefail

# ── Configuration ────────────────────────────────────────────────────
# *** EDIT THESE FOR YOUR SETUP ***
REPO_URL="https://github.com/YOUR_USER/sbbs-webui.git"
INSTALL_DIR="/opt/sbbs-webui"
SBBSDIR="${INSTALL_DIR}/sbbs"
WEB_DOCROOT="/var/www/html/bbs.example.com"
SERVICE_USER="sbbs"
SERVICE_GROUP="sbbs"

# ── Colors ───────────────────────────────────────────────────────────
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
CYAN='\033[0;36m'
NC='\033[0m'

info()  { echo -e "${GREEN}[INFO]${NC}  $*"; }
warn()  { echo -e "${YELLOW}[WARN]${NC}  $*"; }
error() { echo -e "${RED}[ERROR]${NC} $*" >&2; }
step()  { echo -e "\n${CYAN}════════════════════════════════════════════════════${NC}"; echo -e "${CYAN}  $*${NC}"; echo -e "${CYAN}════════════════════════════════════════════════════${NC}\n"; }

# ── Preflight ────────────────────────────────────────────────────────
preflight() {
    if [[ $EUID -ne 0 ]]; then
        error "This script must be run as root."
        exit 1
    fi

    if ! command -v apache2 &>/dev/null; then
        error "Apache2 not found. Install LAMP stack first."
        exit 1
    fi

    if ! command -v php &>/dev/null; then
        error "PHP not found. Install php and php-curl at minimum."
        exit 1
    fi

    info "Preflight checks passed."
}

# ── Step 1: System dependencies ──────────────────────────────────────
install_dependencies() {
    step "Step 1/9: Installing system dependencies"

    apt-get update -qq

    # Build tools for Synchronet
    apt-get install -y \
        build-essential \
        perl \
        zip \
        git \
        gdb \
        libarchive-dev \
        libncursesw5-dev \
        libnspr4-dev \
        libcap-dev \
        libsystemd-dev \
        pkg-config \
        python3 \
        python-is-python3 \
        wget \
        curl \
        unzip

    # PHP extensions (some may already be present with LAMP)
    apt-get install -y \
        php-curl \
        php-json 2>/dev/null || true

    # Enable Apache mod_rewrite (needed for PHP frontend routing)
    a2enmod rewrite 2>/dev/null || true

    info "Dependencies installed."
}

# ── Step 2: Create service user ──────────────────────────────────────
create_service_user() {
    step "Step 2/9: Creating service user '${SERVICE_USER}'"

    if id "${SERVICE_USER}" &>/dev/null; then
        info "User '${SERVICE_USER}' already exists."
    else
        useradd --system --shell /usr/sbin/nologin --home-dir "${INSTALL_DIR}" \
            --create-home "${SERVICE_USER}"
        info "User '${SERVICE_USER}' created."
    fi
}

# ── Step 3: Clone project repo ───────────────────────────────────────
clone_repo() {
    step "Step 3/9: Cloning project repository"

    if [[ -d "${INSTALL_DIR}/.git" ]]; then
        info "Repo already cloned at ${INSTALL_DIR}, pulling latest..."
        cd "${INSTALL_DIR}"
        git pull --ff-only || warn "Pull failed — continuing with existing code."
    else
        # Clone into install dir (needs SSH key access)
        if [[ -d "${INSTALL_DIR}" ]] && [[ "$(ls -A "${INSTALL_DIR}" 2>/dev/null)" ]]; then
            # Install dir exists and is non-empty (from useradd --create-home)
            # Clone to temp then move contents
            local tmpdir
            tmpdir=$(mktemp -d)
            git clone "${REPO_URL}" "${tmpdir}/repo"
            cp -a "${tmpdir}/repo/." "${INSTALL_DIR}/"
            rm -rf "${tmpdir}"
        else
            mkdir -p "$(dirname "${INSTALL_DIR}")"
            git clone "${REPO_URL}" "${INSTALL_DIR}"
        fi
        info "Repository cloned to ${INSTALL_DIR}"
    fi
}

# ── Step 4: Build Synchronet ─────────────────────────────────────────
build_synchronet() {
    step "Step 4/9: Building Synchronet (this takes 10-20 minutes on first build)"

    local repo_dir="${SBBSDIR}/repo"

    # Clone Synchronet source if not present
    if [[ -d "${repo_dir}/.git" ]]; then
        info "Synchronet source already cloned, pulling latest..."
        cd "${repo_dir}"
        git pull --ff-only || warn "Pull failed — continuing with existing source."
    else
        info "Cloning Synchronet source..."
        mkdir -p "${SBBSDIR}"
        cd "${SBBSDIR}"
        git clone "https://gitlab.synchro.net/main/sbbs.git" repo
    fi

    info "Compiling Synchronet..."
    cd "${repo_dir}/src/sbbs3"
    make RELEASE=1

    info "Creating symlinks to exec/..."
    mkdir -p "${SBBSDIR}/exec"
    export SBBSEXEC="${SBBSDIR}/exec"
    make RELEASE=1 symlinks

    info "Synchronet build complete."
}

# ── Step 5: Set up Synchronet directory structure ────────────────────
setup_synchronet_dirs() {
    step "Step 5/9: Setting up Synchronet directory structure"

    local repo_dir="${SBBSDIR}/repo"

    mkdir -p "${SBBSDIR}"/{data,temp,text,node1,node2,node3,node4,fido,mods}
    mkdir -p "${SBBSDIR}/data/verify_tokens"
    mkdir -p "${SBBSDIR}/data/mailrate"

    # Symlink JS runtime files from repo/exec/ into exec/
    info "Linking runtime JS files..."
    for f in "${repo_dir}"/exec/*.js; do
        local bn
        bn=$(basename "$f")
        [[ ! -e "${SBBSDIR}/exec/${bn}" ]] && ln -sf "$f" "${SBBSDIR}/exec/${bn}"
    done
    for d in "${repo_dir}"/exec/*/; do
        local dn
        dn=$(basename "$d")
        [[ ! -e "${SBBSDIR}/exec/${dn}" ]] && ln -sf "$d" "${SBBSDIR}/exec/${dn}"
    done

    # Symlink text/ directory contents
    for f in "${repo_dir}"/text/*; do
        local bn
        bn=$(basename "$f")
        [[ ! -e "${SBBSDIR}/text/${bn}" ]] && ln -sf "$f" "${SBBSDIR}/text/${bn}"
    done

    # Copy ctrl/ defaults that aren't already in the repo's ctrl/
    # The repo already has customized ctrl/ files — only fill gaps from stock
    for f in "${repo_dir}"/ctrl/*; do
        local bn
        bn=$(basename "$f")
        [[ ! -e "${SBBSDIR}/ctrl/${bn}" ]] && cp -r "$f" "${SBBSDIR}/ctrl/${bn}"
    done

    # Copy node.ini to each node directory
    if [[ -f "${repo_dir}/node1/node.ini" ]]; then
        for n in 1 2 3 4; do
            cp -n "${repo_dir}/node1/node.ini" "${SBBSDIR}/node${n}/node.ini" 2>/dev/null || true
        done
    fi

    info "Directory structure ready."
}

# ── Step 6: Configure Synchronet for production ─────────────────────
configure_synchronet() {
    step "Step 6/9: Configuring Synchronet for production"

    local ini_file="${SBBSDIR}/ctrl/sbbs.ini"

    if [[ ! -f "${ini_file}" ]]; then
        error "sbbs.ini not found — ctrl/ setup may have failed."
        return 1
    fi

    # Bind to localhost only (Apache reverse-proxies or direct Telnet/SSH)
    sed -i '/^\[Global\]/,/^\[/ {
        s/^\(\s*Interface\s*=\s*\).*/\1127.0.0.1/
    }' "${ini_file}"

    # Non-privileged ports (running as sbbs user, not root)
    sed -i 's/^\(\s*TelnetPort\s*=\s*\).*/\12323/' "${ini_file}"
    sed -i 's/^\(\s*SSHPort\s*=\s*\).*/\12222/' "${ini_file}"

    # Web server on 8080, localhost only, our web root
    sed -i '/^\[Web\]/,/^\[/ {
        s/^\(\s*Port\s*=\s*\).*/\18080/
        s/^\(\s*Interface\s*=\s*\).*/\1127.0.0.1/
        s|^\(\s*RootDirectory\s*=\s*\).*|\1../web/root|
    }' "${ini_file}"

    # Disable FTP and Mail servers
    sed -i '/^\[Mail\]/,/^\[/ s/^\(\s*AutoStart\s*=\s*\).*/\1false/' "${ini_file}"
    sed -i '/^\[FTP\]/,/^\[/ s/^\(\s*AutoStart\s*=\s*\).*/\1false/' "${ini_file}"

    info "sbbs.ini configured (telnet:2323, ssh:2222, web:8080, localhost-only)."
}

# ── Step 7: Deploy PHP frontend ─────────────────────────────────────
deploy_php_frontend() {
    step "Step 7/9: Deploying PHP frontend"

    # Create docroot if it doesn't exist
    mkdir -p "${WEB_DOCROOT}"

    # Copy web files from repo
    cp -a "${INSTALL_DIR}/web/." "${WEB_DOCROOT}/"

    # Create data directories
    mkdir -p "${WEB_DOCROOT}/data/web_sessions"

    # Set ownership so Apache can write sessions
    chown -R www-data:www-data "${WEB_DOCROOT}/data"
    chmod -R 755 "${WEB_DOCROOT}"
    chmod -R 770 "${WEB_DOCROOT}/data"

    # Create .env from template if it doesn't exist
    if [[ ! -f "${WEB_DOCROOT}/.env" ]]; then
        cp "${WEB_DOCROOT}/.env.example" "${WEB_DOCROOT}/.env"
        chmod 640 "${WEB_DOCROOT}/.env"
        chown root:www-data "${WEB_DOCROOT}/.env"
        warn ".env created from template — YOU MUST EDIT IT with real secrets:"
        warn "  ${WEB_DOCROOT}/.env"
    else
        info ".env already exists, skipping."
    fi

    # Protect .env from web access (belt + suspenders with .htaccess)
    if ! grep -q '\.env' "${WEB_DOCROOT}/.htaccess" 2>/dev/null; then
        cat >> "${WEB_DOCROOT}/.htaccess" <<'HTACCESS'

# Protect .env file
<Files ".env">
    Require all denied
</Files>
<Files ".env.example">
    Require all denied
</Files>
HTACCESS
        info "Added .env protection to .htaccess"
    fi

    info "PHP frontend deployed to ${WEB_DOCROOT}"
}

# ── Step 8: Set up API key config ────────────────────────────────────
setup_api_key() {
    step "Step 8/9: Setting up API key configuration"

    local ini_file="${SBBSDIR}/ctrl/api_config.ini"
    local example_file="${SBBSDIR}/ctrl/api_config.ini.example"

    if [[ ! -f "${ini_file}" ]]; then
        if [[ -f "${example_file}" ]]; then
            cp "${example_file}" "${ini_file}"
            warn "api_config.ini created from template — YOU MUST EDIT IT with your API key:"
            warn "  ${ini_file}"
        else
            cat > "${ini_file}" <<'INI'
[api]
key=your-api-key-here
INI
            warn "api_config.ini created — YOU MUST EDIT IT with your API key:"
            warn "  ${ini_file}"
        fi
    else
        info "api_config.ini already exists, skipping."
    fi

    # The API key in api_config.ini must match the API_KEY in .env
    warn "IMPORTANT: The API key must match between:"
    warn "  ${ini_file}  (SSJS side)"
    warn "  ${WEB_DOCROOT}/.env        (PHP side)"
}

# ── Step 9: Install systemd service ─────────────────────────────────
install_service() {
    step "Step 9/9: Installing systemd service"

    local service_file="/etc/systemd/system/sbbs.service"

    # Write service file with correct paths
    cat > "${service_file}" <<EOF
# Synchronet BBS systemd service
# Auto-generated by deploy_vps.sh

[Unit]
Description=Synchronet BBS
Documentation=http://wiki.synchro.net/
After=syslog.target network-online.target

[Service]
Type=forking
NotifyAccess=all
Environment=SBBSCTRL=${SBBSDIR}/ctrl
User=${SERVICE_USER}
Group=${SERVICE_GROUP}
ExecStart=${SBBSDIR}/exec/sbbs d
ExecReload=/bin/kill -HUP \$MAINPID
Restart=on-failure
RestartSec=30
LimitNOFILE=10000

[Install]
WantedBy=multi-user.target
EOF

    # Set ownership of sbbs directories
    chown -R "${SERVICE_USER}:${SERVICE_GROUP}" "${SBBSDIR}"

    systemctl daemon-reload
    systemctl enable sbbs

    info "Systemd service installed and enabled."
    info "Start with: systemctl start sbbs"
}

# ── Post-install summary ─────────────────────────────────────────────
print_summary() {
    echo ""
    echo "============================================================"
    echo "  Synchronet Web UI — Deployment Complete"
    echo "============================================================"
    echo ""
    echo "  Install dir:  ${INSTALL_DIR}"
    echo "  Synchronet:   ${SBBSDIR}"
    echo "  PHP frontend: ${WEB_DOCROOT}"
    echo "  Service user: ${SERVICE_USER}"
    echo ""
    echo "  ── MANUAL STEPS REQUIRED ──"
    echo ""
    echo "  1. Edit secrets (use the SAME API key in both):"
    echo ""
    echo "     nano ${WEB_DOCROOT}/.env"
    echo "     nano ${SBBSDIR}/ctrl/api_config.ini"
    echo ""
    echo "  2. Run scfg to configure BBS settings:"
    echo ""
    echo "     sudo -u ${SERVICE_USER} SBBSCTRL=${SBBSDIR}/ctrl ${SBBSDIR}/exec/scfg"
    echo ""
    echo "     In scfg:"
    echo "     - Set BBS name (System > BBS Name)"
    echo "     - Create message group 'Main'"
    echo "     - Add sub-boards: GENERAL, TECH, CREATIVE, SYSOP"
    echo "     - Set 'post_ars LEVEL 60' on each sub-board"
    echo ""
    echo "  3. Start Synchronet:"
    echo ""
    echo "     systemctl start sbbs"
    echo "     systemctl status sbbs"
    echo "     journalctl -f -u sbbs"
    echo ""
    echo "  4. Create sysop account (first telnet login):"
    echo ""
    echo "     telnet localhost 2323"
    echo ""
    echo "  5. Verify web API:"
    echo ""
    echo "     curl http://localhost:8080/api/areas.ssjs"
    echo ""
    echo "  6. Verify PHP frontend:"
    echo ""
    echo "     curl -I https://your-domain.com/"
    echo ""
    echo "  7. Set up SSL (if not already done):"
    echo ""
    echo "     apt install certbot python3-certbot-apache"
    echo "     certbot --apache -d your-domain.com"
    echo ""
    echo "  ── FIREWALL (if using ufw) ──"
    echo ""
    echo "     ufw allow 80/tcp     # HTTP (certbot + redirect)"
    echo "     ufw allow 443/tcp    # HTTPS"
    echo "     ufw allow 2323/tcp   # Telnet"
    echo "     ufw allow 2222/tcp   # SSH (BBS)"
    echo ""
    echo "============================================================"
}

# ── Main ─────────────────────────────────────────────────────────────
main() {
    info "Synchronet Web UI VPS Deployment"
    info "Target: ${INSTALL_DIR}"
    echo ""

    preflight
    install_dependencies
    create_service_user
    clone_repo
    build_synchronet
    setup_synchronet_dirs
    configure_synchronet
    deploy_php_frontend
    setup_api_key
    install_service
    print_summary

    info "Deployment complete."
}

main "$@"
