# Rollen und Rechte – finance

> Erzeugt mit `php artisan eduksx:rollen-rechte` aus `config/eduksx.php` (`access`) – nicht von Hand ändern.
> Regeln: EduKSX-Architektur KONZEPT-ROLLEN (RO1–RO3). Geprüft wird immer das Recht, nie der Rollenname.

| Recht | Bezeichnung | Scope | Schutzklasse | `reader` | `editor` | `admin` | Super-Admin |
| --- | --- | --- | --- | :---: | :---: | :---: | :---: |
| `administration.access` | Zugang zur Administration | `finance:administration.admin` | privileged |  |  | ✓ | ✓ |
| `finance.admin` | Konten, Rollen und Einstellungen verwalten | `finance:finance.admin` | privileged |  |  | ✓ | ✓ |
| `finance.credits` | Beschlüsse erfassen: Budget, Nachtrags- und Verpflichtungskredite | `finance:finance.write` | normal |  |  | ✓ | ✓ |
| `finance.import` | Excel importieren, Jahre anlegen und ersetzen | `finance:finance.admin` | privileged |  |  | ✓ | ✓ |
| `finance.read` | Budget und Rechnungskontrolle lesen, exportieren | `finance:finance.read` | normal | ✓ | ✓ | ✓ | ✓ |
| `finance.write` | Rechnungen und Budget bearbeiten | `finance:finance.write` | normal |  | ✓ | ✓ | ✓ |

Schutzklassen: `normal`; `privileged` verlangt den zweiten Faktor; `system` nur Super-Admin.
Super-Admin: alle Rechte ausser besonders schützenswerten (–); dafür braucht auch er eine Rolle (RO3) oder den
protokollierten Notfallzugriff: je Organisation höchstens 60 Minuten, mit Step-up und Grund, Meldung an die Admins (#66).
