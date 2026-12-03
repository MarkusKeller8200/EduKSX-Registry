# EduKSX-Registry – Projektstand

> Stand 2026-12-03: Repository nach Blueprint eingerichtet, Laravel-Grundgerüst ohne Fachfunktionen. Als
> Nächstes: Konzept registry freigeben, danach Klasseneinteilung und Schullaufbahn.

## Umgesetzt

| Bereich | Stand | Seit Version | Konzept |
|---|---|---|---|
| Grundgerüst (Laravel, Inertia, `eduksx/core`, Steckbrief, `/health`, Docker, CI) | angelegt, CI-Lauf ausstehend | – | `docs/PROJEKTSTART.md` |
| Konzept registry | Entwurf | – | `docs/KONZEPT-REGISTRY.md` |

## Offen bzw. geplant

- Meilenstein «0.1.0 – Grundgerüst»: Konzept, Grundgerüst, Klasseneinteilung, Schullaufbahn (Issues noch anzulegen)
- Sammlungen Fehler / Verbesserungen / Funktionen: nur nach Freigabe

## Technik

- Laravel 13 / PHP 8.5, Inertia + React + TypeScript, Tailwind + `@eduksx/ui`, `eduksx/core` ^0.4 (Modulschlüssel
  `registry`, `config/eduksx.php`). SQLite `storage/app/database/registry.sqlite` bzw. PostgreSQL 18.
- API nur `/api/v1/…`, Vertrag `openapi/registry-v1.json`; Steckbrief `/.well-known/eduksx-module.json`.
- Docker: `Dockerfile`, `docker/entrypoint.sh` (Sicherung vor Migration), `docker/compose.yaml`.
- Prüfen: `composer ci:check`
