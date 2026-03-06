#!/usr/bin/env bash
#
# setup_synchronet.sh — Automated Synchronet BBS install + build
#
# Environment: Debian 12
# Usage: bash install/setup_synchronet.sh
#
set -euo pipefail

SBBSDIR="${SBBSDIR:-/home/nick/Projects/Code_Projects/bbsproject2/sbbs}"
REPO_URL="https://gitlab.synchro.net/main/sbbs.git"

# ── Colors ──────────────────────────────────────────────────────────
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

info()  { echo -e "${GREEN}[INFO]${NC}  $*"; }
warn()  { echo -e "${YELLOW}[WARN]${NC}  $*"; }
error() { echo -e "${RED}[ERROR]${NC} $*" >&2; }

# ── Step 1: Install build dependencies ──────────────────────────────
install_dependencies() {
    info "Installing build dependencies..."
    sudo apt-get update -qq
    sudo apt-get install -y \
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
    info "Dependencies installed."
}

# ── Step 2: Clone and build ─────────────────────────────────────────
clone_and_build() {
    local repo_dir="${SBBSDIR}/repo"

    if [ -d "${repo_dir}/.git" ]; then
        info "Repository already cloned at ${repo_dir}, pulling latest..."
        cd "${repo_dir}"
        git pull --ff-only || warn "Pull failed — continuing with existing source."
    else
        info "Cloning Synchronet repository..."
        mkdir -p "${SBBSDIR}"
        cd "${SBBSDIR}"
        git clone "${REPO_URL}" repo
    fi

    info "Building Synchronet (this will take 10-20 minutes on first build)..."
    cd "${repo_dir}/src/sbbs3"
    make RELEASE=1

    info "Build complete. Creating symlinks..."
    mkdir -p "${SBBSDIR}/exec"
    export SBBSEXEC="${SBBSDIR}/exec"
    make RELEASE=1 symlinks
    info "Symlinks created in ${SBBSDIR}/exec/"
}

# ── Step 3: Create directory structure + link runtime files ─────────
create_directories() {
    local repo_dir="${SBBSDIR}/repo"

    info "Creating directory structure..."
    mkdir -p "${SBBSDIR}"/{ctrl,data,text,web/root/api,node1,node2,node3,node4}

    # Symlink JS files and subdirs from repo/exec/ into exec/
    info "Linking runtime JS files from repo..."
    for f in "${repo_dir}"/exec/*.js; do
        local bn
        bn=$(basename "$f")
        [ ! -e "${SBBSDIR}/exec/${bn}" ] && ln -sf "$f" "${SBBSDIR}/exec/${bn}"
    done
    for d in "${repo_dir}"/exec/*/; do
        local dn
        dn=$(basename "$d")
        [ ! -e "${SBBSDIR}/exec/${dn}" ] && ln -sf "$d" "${SBBSDIR}/exec/${dn}"
    done

    # Symlink text/ directory contents
    for f in "${repo_dir}"/text/*; do
        local bn
        bn=$(basename "$f")
        [ ! -e "${SBBSDIR}/text/${bn}" ] && ln -sf "$f" "${SBBSDIR}/text/${bn}"
    done

    # Copy ctrl/ defaults (writable copies — scfg modifies these)
    for f in "${repo_dir}"/ctrl/*; do
        local bn
        bn=$(basename "$f")
        [ ! -e "${SBBSDIR}/ctrl/${bn}" ] && cp -r "$f" "${SBBSDIR}/ctrl/${bn}"
    done

    info "Directories and runtime files set up."
}

configure_sbbs_ini() {
    local ini_file="${SBBSDIR}/ctrl/sbbs.ini"

    if [ ! -f "${ini_file}" ]; then
        error "sbbs.ini not found at ${ini_file} — ctrl/ copy may have failed."
        return 1
    fi

    info "Configuring sbbs.ini for local development..."

    # Bind globally to localhost only
    sed -i 's/^\(\s*Interface\s*=\s*\)0\.0\.0\.0,.*/\1127.0.0.1/' "${ini_file}"

    # Use non-privileged ports
    sed -i 's/^\(\s*TelnetPort\s*=\s*\).*/\12323/' "${ini_file}"
    sed -i 's/^\(\s*SSHPort\s*=\s*\).*/\12222/' "${ini_file}"

    # Web server: port 8080, point to our web root
    sed -i '/^\[Web\]/,/^\[/ {
        s/^\(\s*Port\s*=\s*\).*/\18080/
        s/^\(\s*Interface\s*=\s*\)$/\1127.0.0.1/
        s|^\(\s*RootDirectory\s*=\s*\).*|\1../web/root|
    }' "${ini_file}"

    # Disable FTP and Mail servers
    sed -i '/^\[Mail\]/,/^\[/ s/^\(\s*AutoStart\s*=\s*\).*/\1false/' "${ini_file}"
    sed -i '/^\[FTP\]/,/^\[/ s/^\(\s*AutoStart\s*=\s*\).*/\1false/' "${ini_file}"

    info "sbbs.ini configured (telnet:2323, ssh:2222, web:8080, FTP/Mail disabled)."
}

# ── Step 4: Print post-install instructions ─────────────────────────
print_instructions() {
    echo ""
    echo "============================================================"
    echo "  Synchronet BBS — Build Complete"
    echo "============================================================"
    echo ""
    echo "  SBBSDIR: ${SBBSDIR}"
    echo ""
    echo "  MANUAL STEPS REQUIRED:"
    echo ""
    echo "  1. Run scfg to configure the BBS:"
    echo "     export SBBSCTRL=${SBBSDIR}/ctrl"
    echo "     ${SBBSDIR}/exec/scfg"
    echo ""
    echo "     In scfg:"
    echo "     - Set BBS name under System > BBS Name"
    echo "     - Create message group 'Main'"
    echo "     - Add sub-boards: GENERAL, TECH, CREATIVE, SYSOP"
    echo "       (Under Message Areas > Main > Add Sub-board)"
    echo "     - Configure sysop account under System > Operator"
    echo ""
    echo "  2. Start Synchronet:"
    echo "     export SBBSCTRL=${SBBSDIR}/ctrl"
    echo "     ${SBBSDIR}/exec/sbbs"
    echo ""
    echo "  3. Verify web server:"
    echo "     curl http://localhost:8080/api/areas.ssjs"
    echo ""
    echo "  4. Create sysop account:"
    echo "     Connect via telnet: telnet localhost 2323"
    echo "     First login creates the sysop account."
    echo ""
    echo "============================================================"
}

# ── Main ────────────────────────────────────────────────────────────
main() {
    info "Synchronet BBS Setup — SBBSDIR=${SBBSDIR}"
    echo ""

    install_dependencies
    clone_and_build
    create_directories
    configure_sbbs_ini
    print_instructions

    info "Setup complete."
}

main "$@"
