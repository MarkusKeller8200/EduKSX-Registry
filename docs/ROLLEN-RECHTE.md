# Rollen und Rechte – registry

> Erzeugt mit `php artisan eduksx:rollen-rechte` aus `config/eduksx.php` (`access`) – nicht von Hand ändern.
> Regeln: EduKSX-Architektur KONZEPT-ROLLEN (RO1–RO3). Geprüft wird immer das Recht, nie der Rollenname.

| Recht | Bezeichnung | Scope | Schutzklasse | `reader` | `editor` | `admin` | `school_head` | `special_needs` | Super-Admin |
| --- | --- | --- | --- | :---: | :---: | :---: | :---: | :---: | :---: |
| `imports.write` | Schülerlisten importieren | `registry:imports.write` | normal |  | ✓ | ✓ |  |  | ✓ |
| `invitations.write` | Zugänge der Klassenlehrpersonen versenden und widerrufen | `registry:invitations.write` | normal |  | ✓ | ✓ |  |  | ✓ |
| `placement_decisions.read` | Stand der Zuteilungsentscheide lesen | `registry:placement_decisions.read` | normal | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `placement_decisions.read_sensitive` | Zuteilung, Elternerklärung und Bemerkungen lesen | `registry:placement_decisions.read` | normal, besonders schützenswert |  |  | ✓ | ✓ |  | ✓ |
| `transition_rounds.admin` | Übertrittsrunden abschliessen und löschen | `registry:transition_rounds.admin` | privileged |  |  | ✓ |  |  | ✓ |
| `transition_rounds.read` | Übertrittsrunden lesen | `registry:transition_rounds.read` | normal | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `transition_rounds.write` | Übertrittsrunden anlegen und bearbeiten | `registry:transition_rounds.write` | normal |  | ✓ | ✓ |  |  | ✓ |
| `transition_students.read_ahv` | AHV-Nummer lesen (K3) | `registry:transition_students.read` | normal, besonders schützenswert |  |  | ✓ |  |  | ✓ |
| `transition_students.read_personal` | Erweiterte Personalien und Eltern lesen (K2) | `registry:transition_students.read` | normal |  | ✓ | ✓ | ✓ | ✓ | ✓ |
| `transition_students.read_special_needs` | Sonderpädagogische Massnahmen lesen (K4) | `registry:transition_students.read` | normal, besonders schützenswert |  |  | ✓ | ✓ | ✓ | ✓ |

Schutzklassen: `normal`; `privileged` verlangt den zweiten Faktor; `system` nur Super-Admin.
