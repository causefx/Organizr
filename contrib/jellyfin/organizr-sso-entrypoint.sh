#!/bin/sh
# Entrypoint wrapper for the jellyfin/jellyfin image that injects the Organizr SSO bridge.
#
# The image's web client lives in a read-only, root-owned directory, so this copies it to a
# writable location on every start (picking up Jellyfin upgrades), adds the bridge script
# to the top of <head>, and points Jellyfin at the copy via JELLYFIN_WEB_DIR.
set -e

SRC="${ORGANIZR_SSO_WEB_SRC:-/jellyfin/jellyfin-web}"
DEST="${JELLYFIN_WEB_DIR:-/cache/jellyfin-web-organizr}"
BRIDGE="${ORGANIZR_SSO_BRIDGE:-/organizr-sso/jellyfin-sso-bridge.js}"

if [ "$DEST" = "$SRC" ]; then
	echo "organizr-sso: set JELLYFIN_WEB_DIR to a writable path (e.g. /cache/jellyfin-web-organizr)" >&2
elif [ ! -f "$BRIDGE" ]; then
	echo "organizr-sso: $BRIDGE not found, serving the stock web client" >&2
	export JELLYFIN_WEB_DIR="$SRC"
else
	rm -rf "$DEST.tmp"
	cp -R "$SRC" "$DEST.tmp"
	cp "$BRIDGE" "$DEST.tmp/organizr-sso-bridge.js"
	sed -i 's#<head>#<head><script src="organizr-sso-bridge.js"></script>#' "$DEST.tmp/index.html"
	rm -rf "$DEST"
	mv "$DEST.tmp" "$DEST"
	export JELLYFIN_WEB_DIR="$DEST"
	echo "organizr-sso: serving patched web client from $DEST"
fi

exec /jellyfin/jellyfin "$@"
