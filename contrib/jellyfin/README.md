# Jellyfin SSO on its own subdomain

Organizr's Jellyfin SSO signs you in to Jellyfin and stores the session in a
`jellyfin_credentials` cookie. Jellyfin's web client keeps its session in
`localStorage`, which browsers scope to a single origin. Out of the box that only works
when Jellyfin is served from the same (sub)domain as Organizr, such as
`organizr.example.com/jellyfin`.

The bridge script in [`js/jellyfin-sso-bridge.js`](../../js/jellyfin-sso-bridge.js) removes
that limit. Organizr already sets the cookie on the parent domain (`.example.com`), so a
small script running inside Jellyfin web can copy it into Jellyfin's `localStorage`. Any
subdomain then works, for example `homepage.example.com` for Organizr and
`jellyfin.example.com` for Jellyfin.

## Requirements

- Organizr and Jellyfin share a parent domain (`*.example.com`).
- Both are served over HTTPS. Organizr marks the cookie `Secure` behind HTTPS.
- In Organizr, under **Settings > System Settings > SSO > Jellyfin**, set:
  - **Jellyfin API URL**: an address Organizr can reach (e.g. `http://192.168.1.10:8096`).
  - **Jellyfin SSO URL**: the public URL you open Jellyfin at (e.g. `https://jellyfin.example.com`).
  - **Enable** turned on.

## Install the bridge with the Jellyfin plugin (recommended)

The [Organizr SSO plugin for Jellyfin](https://github.com/joshlove007/jellyfin-plugin-organizr-sso)
serves the bridge and adds it to Jellyfin web as the page is served. It doesn't change any
files, so it works with the read-only web client in the Docker image and survives Jellyfin
upgrades. It supports Jellyfin 10.11 and 12.

1. In Jellyfin, open **Dashboard > Plugins > Repositories** and add this repository URL:

   ```
   https://raw.githubusercontent.com/joshlove007/jellyfin-plugin-organizr-sso/manifest/manifest.json
   ```

2. Open **Catalog**, install **Organizr SSO**, and restart Jellyfin.

The plugin's README has a manual install option and steps to verify it's working.

## Install the bridge by hand (Docker)

If you'd rather not install a plugin, `organizr-sso-entrypoint.sh` wraps the
`jellyfin/jellyfin` entrypoint. On every start it copies the stock web client to a writable
folder, adds the bridge to the top of `<head>`, and serves that copy. Jellyfin upgrades keep
working because the copy is rebuilt from the image each time.

1. Put `organizr-sso-entrypoint.sh` and `js/jellyfin-sso-bridge.js` in a folder on the host,
   such as `/volume1/docker/jellyfin/organizr-sso/`.
2. Add this to the Jellyfin service in your compose file:

   ```yaml
   services:
     jellyfin:
       image: jellyfin/jellyfin:latest
       entrypoint: ["/bin/sh", "/organizr-sso/organizr-sso-entrypoint.sh"]
       environment:
         JELLYFIN_WEB_DIR: /cache/jellyfin-web-organizr
       volumes:
         - /volume1/docker/jellyfin/organizr-sso:/organizr-sso:ro
         # ...your existing volumes
   ```

3. Recreate the container. The log shows
   `organizr-sso: serving patched web client from /cache/jellyfin-web-organizr`.

If the bridge file is missing, the wrapper falls back to the stock web client.

## Behaviour

- After you sign in to Organizr, opening Jellyfin signs you in as the same user.
- Signing out of Organizr also clears the session it handed to Jellyfin. Sessions you
  started by signing in to Jellyfin directly are left alone.
- Signing out of Jellyfin manually sticks until your next Organizr sign-in.
