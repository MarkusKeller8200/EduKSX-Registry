# Changelog – EduKSX-Registry

Format angelehnt an [Keep a Changelog](https://keepachangelog.com/de/), Versionen nach
[Semantic Versioning](https://semver.org/lang/de/) (MAJOR.MINOR.PATCH). Neue Einträge kommen laufend unter
**Unveröffentlicht**; `python3 .github/blueprint/release.py set X.Y.Z --commit` macht daraus eine Version.

## [Unveröffentlicht]

### Hinzugefügt

- Repository nach my-github-blueprint eingerichtet: Issues mit Freigabe, Meilensteine, Release, CodeQL,
  Dependabot, Fremdkomponenten, Konformität, Entwicklungsteam als Claude-Subagents.
- Laravel-Grundgerüst wie EduKSX-Glossary: Laravel 13, Inertia, React, TypeScript, Tailwind und `@eduksx/ui`;
  `eduksx/core` mit Modulschlüssel `registry`, Steckbrief, `/up` und `/health`; OpenAPI-Gerüst
  `openapi/registry-v1.json`; Konformitätstest; Docker-Image; Workflow `ci` (SQLite und PostgreSQL).
- Konzeptentwurf `docs/KONZEPT-REGISTRY.md` und Steckbrief `docs/PROJEKTSTART.md`.
