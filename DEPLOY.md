# Ausrollen von EduKSX-Registry

Gleiches Muster wie EduKSX-Glossary: GitHub baut ein Image (`ghcr.io/markuskeller8200/eduksx-registry`), der Workflow
**deploy** meldet sich per SSH als Benutzer `deploy` auf dem Server an und darf dort nur
`/usr/local/bin/registry-deploy` ausführen ([docker/server/registry-deploy.sh](docker/server/registry-deploy.sh)):
compose-Dateien übernehmen, Image holen, starten, `/up` prüfen, bei Fehler zurück auf das vorherige Image.

| Umgebung | Server | Adresse | Wann | Daten |
|---|---|---|---|---|
| dev | Hostinger-VPS (neben Glossary und Intranet, Traefik) | `registry-dev.markussx.ch` | jeder Merge auf `main`; Feature-Branch von Hand (Actions → image → Run workflow) | **nur erfundene Testdaten** (DB B12), kein echter Mailversand |
| test/prod | noch offen (Schweiz, ohne Cloudflare-Proxy; KONZEPT-UEBERTRITT §6) | – | – | erst nach Freigabe Datenschutz |

## Einmalig auf dem Server (hPanel → VPS → Browser-Terminal, als root)

Der Benutzer `deploy` besteht bereits (Glossary). Für Registry kommt ein eigener Schlüssel dazu.

```bash
# 1. Ordner und Umgebung
install -d -m 750 -o deploy -g deploy /docker/registry
cat > /docker/registry/.env <<'ENV'
COMPOSE_FILE=compose.yaml:compose.traefik.yaml
REGISTRY_HOST=registry-dev.markussx.ch
APP_ENV=staging
APP_DEBUG=false
LOG_LEVEL=info
MAIL_MAILER=log
EDUKSX_AUTH_LOCAL=true
ENV
chown deploy:deploy /docker/registry/.env && chmod 600 /docker/registry/.env

# 2. Erzwungener Befehl
curl -fsSL https://raw.githubusercontent.com/MarkusKeller8200/EduKSX-Registry/main/docker/server/registry-deploy.sh \
  -o /tmp/registry-deploy.sh
less /tmp/registry-deploy.sh                       # kurz ansehen
install -m 755 -o root -g root /tmp/registry-deploy.sh /usr/local/bin/registry-deploy

# 3. Schlüssel nur für Registry, darf nur registry-deploy ausführen
ssh-keygen -t ed25519 -N "" -C "github-deploy-registry-deploy" -f /root/registry-deploy-neu
printf 'command="/usr/local/bin/registry-deploy",no-port-forwarding,no-agent-forwarding,no-X11-forwarding,no-pty %s\n' \
  "$(cat /root/registry-deploy-neu.pub)" >> /home/deploy/.ssh/authorized_keys
cat /root/registry-deploy-neu                      # → Secret VPS_SSH_KEY (ganzer Inhalt)
```

## DNS (markussx.ch)

`A registry-dev → 76.13.156.138` (gleiche IP wie glossary-dev), **nur DNS** (graue Wolke, kein Cloudflare-Proxy).

## GitHub (EduKSX-Registry)

| Wo | Eintrag |
|---|---|
| Settings → Environments → **New environment** `dev` → Secrets | `VPS_SSH_KEY` = Inhalt von `/root/registry-deploy-neu`; `VPS_KNOWN_HOSTS` = gleicher Wert wie im Glossary (sonst `ssh-keyscan -t ed25519 76.13.156.138`) |
| Environment **dev** → Variables | `VPS_HOST=76.13.156.138`, `VPS_USER=deploy`, `REGISTRY_HOST=registry-dev.markussx.ch` |
| Settings → Secrets and variables → Actions → **Variables** (Repository) | `DEPLOY_ENABLED=true` |

## Erstes Ausrollen

1. Actions → **image** → Run workflow (Branch `main` oder ein Feature-Branch). Baut, prüft und rollt aus.
2. Nach dem ersten Lauf ist das Paket privat: GitHub → Profil → Packages → `eduksx-registry` → Package settings →
   Change visibility → **Public** (der Server holt ohne Anmeldung). Danach Actions → **deploy** → Run workflow mit dem Tag
   aus der Zusammenfassung von **image**.
3. Prüfen: `https://registry-dev.markussx.ch/up` antwortet.
4. Erstes Verwaltungskonto (sobald Etappe 1 auf dev läuft), im Browser-Terminal:
   `cd /docker/registry && docker compose exec app php artisan registry:konto-anlegen` (Name und E-Mail erfunden
   bzw. dienstlich, TOTP beim ersten Login einrichten).
5. Aufräumen: `shred -u /root/registry-deploy-neu` (privater Schlüssel nur noch in GitHub).

Zustand und Protokoll ohne Shell: `ssh deploy@76.13.156.138 status` bzw. `logs` mit dem Registry-Schlüssel.
